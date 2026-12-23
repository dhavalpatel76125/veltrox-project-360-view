<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\FolderInspector;
use App\Services\LeftOutFiles;
use App\Services\Publisher;
use App\Services\StagedUpload;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UploadController extends Controller
{
    public function __construct(private FolderInspector $inspector) {}

    public function create(): Response
    {
        return Inertia::render('upload', ['project' => null]);
    }

    public function replace(Project $project): Response
    {
        return Inertia::render('upload', ['project' => ['id' => $project->id, 'name' => $project->name, 'url' => $project->url(), 'disabled' => $project->isDisabled()]]);
    }

    /** Folder check shown on screen before anything is uploaded. */
    public function inspect(Request $request): JsonResponse
    {
        $result = $this->inspectFiles($request);
        $projectId = $request->integer('project_id');
        $remembered = $projectId ? Project::find($projectId)?->left_out : null;

        return response()->json([
            ...$result,
            ...LeftOutFiles::apply($result, $remembered ?? []),
            'skipped' => array_slice($result['skipped'], 0, 50),
            'skipped_count' => count($result['skipped']),
        ]);
    }

    public function checkName(Request $request): JsonResponse
    {
        $slug = $this->slug((string) $request->query('name'));
        $existing = $slug === '' ? null : Project::where('slug', $slug)->first();

        return response()->json([
            'url' => $slug === '' ? null : config('veltrox.projects_url').'/'.$slug,
            'error' => $this->slugError($slug, $existing),
            'existing_id' => $existing?->id,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'name' => ['required_without:project_id', 'nullable', 'string', 'max:80'],
            'main' => ['required', 'string'],
            'leave_out' => ['array', 'max:'.config('veltrox.max_files')],
        ]);

        $result = $this->inspectFiles($request);
        $leaveOut = array_flip(array_filter($data['leave_out'] ?? [], 'is_int'));
        $accepted = array_values(array_filter($result['accepted'], fn ($file) => ! isset($leaveOut[$file['index']])));

        if (! in_array($data['main'], array_intersect($result['candidates'], array_column($accepted, 'path')), true)) {
            throw ValidationException::withMessages(['main' => 'Choose the main HTML file.']);
        }

        if (isset($data['project_id'])) {
            $project = Project::findOrFail($data['project_id']);
            [$name, $slug] = [$project->name, $project->slug];
        } else {
            $project = null;
            $name = trim($data['name']);
            $slug = $this->slug($name);

            if ($error = $this->slugError($slug, Project::where('slug', $slug)->first())) {
                throw ValidationException::withMessages(['name' => $error]);
            }
        }

        $layout = $this->inspector->layout($accepted, $data['main']);
        $upload = StagedUpload::create([
            'user_id' => $request->user()->id,
            'project_id' => $data['project_id'] ?? null,
            'name' => $name,
            'slug' => $slug,
            'main' => $data['main'],
            'index' => $layout['main'],
            'redirect' => $layout['redirect'],
            'targets' => $layout['targets'],
            'left_out' => LeftOutFiles::remember($result['accepted'], $leaveOut, $project?->left_out ?? []),
            'sizes' => array_column($accepted, 'size', 'index'),
        ]);

        return response()->json([
            'token' => $upload->token,
            'files' => array_column($accepted, 'index'),
            'chunk_bytes' => config('veltrox.chunk_bytes'),
        ], 201);
    }

    /** Receives one piece of one file. Answers with the stored size so the browser knows where to continue. */
    public function chunk(Request $request, string $token, int $index): JsonResponse
    {
        $upload = $this->findUpload($request, $token);
        abort_if($upload->expectedSize($index) === null, 404);

        $body = $request->getContent(true);
        if ($request->header('Content-Encoding') === 'gzip') {
            stream_filter_append($body, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]);
        }

        $stored = $upload->append($index, (int) $request->query('offset'), $body);

        return response()->json(['stored' => $stored]);
    }

    public function finish(Request $request, string $token, Publisher $publisher): JsonResponse
    {
        $lock = Cache::lock("upload:$token", 300);
        abort_unless($lock->get(), 409, 'This upload is already being finished.');

        try {
            $upload = $this->findUpload($request, $token);
            abort_unless($upload->isComplete(), 409, 'Some files did not arrive completely. Please upload again.');

            $project = $publisher->publish($upload, $request->user());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Someone just used this link. Choose another name.']);
        } catch (ModelNotFoundException) {
            abort(409, 'This project was deleted. Add it again as a new project.');
        } finally {
            $lock->release();
        }

        Inertia::flash('success', match (true) {
            $project->isDisabled() => 'New version is saved. It will be shown when you enable the project.',
            $upload->manifest['project_id'] !== null => 'New version is live on the same link.',
            default => 'Your link is ready.',
        });

        return response()->json(['redirect' => route('projects.show', $project)]);
    }

    /** @return array<string, mixed> */
    private function inspectFiles(Request $request): array
    {
        $request->validate([
            'files' => ['required', 'array', 'max:'.config('veltrox.max_files')],
            'files.*' => ['array:path,size'],
        ], [
            'files.required' => 'This folder is empty.',
            'files.max' => 'This folder has too many files (limit '.config('veltrox.max_files').').',
        ]);

        // Checked by hand: Laravel's per-item rules are slow for thousands of files.
        $files = array_values($request->input('files'));
        foreach ($files as $file) {
            abort_unless(is_string($file['path'] ?? null) && is_int($file['size'] ?? null) && $file['size'] >= 0, 422, 'The file list is not valid.');
        }

        $result = $this->inspector->inspect($files);

        if ($result['main'] === null) {
            throw ValidationException::withMessages(['files' => 'No HTML file found. Choose the folder that has your HTML file inside.']);
        }

        if ($result['size'] > config('veltrox.max_total_bytes')) {
            throw ValidationException::withMessages(['files' => 'This folder is too big. The limit is '.Number::fileSize(config('veltrox.max_total_bytes')).'.']);
        }

        $free = @disk_free_space(storage_path());
        if ($free !== false && $free < $result['size'] + 200 * 1024 * 1024) {
            throw ValidationException::withMessages(['files' => 'The server disk is almost full. Delete old projects first.']);
        }

        return $result;
    }

    private function findUpload(Request $request, string $token): StagedUpload
    {
        return StagedUpload::find($token, $request->user()->id) ?? abort(404, 'This upload has expired. Please upload again.');
    }

    private function slug(string $name): string
    {
        return Str::limit(Str::slug(str_replace(["'", '’', '&'], ['', '', ' and '], $name)), 80, '');
    }

    private function slugError(string $slug, ?Project $existing): ?string
    {
        return match (true) {
            $slug === '' => 'Enter a project name in letters or numbers.',
            in_array($slug, config('veltrox.reserved_slugs'), true) => 'This name is kept for the system. Use another name.',
            $existing !== null => "This link is already used by {$existing->name}.",
            default => null,
        };
    }
}
