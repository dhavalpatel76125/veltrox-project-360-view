<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Version;
use App\Services\Publisher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request): Response|RedirectResponse
    {
        $search = $request->query('search');
        $search = is_string($search) ? Str::limit(trim($search), 100, '') : '';
        $projects = Project::with('liveVersion.user')
            ->tap(fn (Builder $query) => $this->search($query, $search))
            ->latest('updated_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // For example after the last project of the last page was deleted.
        if ($projects->currentPage() > $projects->lastPage()) {
            return redirect($projects->url($projects->lastPage()));
        }

        return Inertia::render('projects/index', [
            'search' => $search,
            'projects' => $projects->getCollection()->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'url' => $project->url(),
                'disabled' => $project->isDisabled(),
                'version' => $project->liveVersion ? $this->version($project->liveVersion) : null,
            ]),
            'pages' => [
                'current' => $projects->currentPage(),
                'last' => $projects->lastPage(),
                'from' => $projects->firstItem() ?? 0,
                'to' => $projects->lastItem() ?? 0,
                'total' => $projects->total(),
            ],
        ]);
    }

    /** Every word must be in the name or the link. A pasted link works too. */
    private function search(Builder $query, string $search): void
    {
        $text = Str::afterLast(rtrim($search, '/'), '/');

        // % and _ mean "anything" in a database search, so they only separate words here.
        foreach (preg_split('/[\s%_\\\\]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn (Builder $query) => $query->whereLike('name', "%$word%")->orWhereLike('slug', "%$word%"));
        }
    }

    public function show(Project $project): Response
    {
        return Inertia::render('projects/show', [
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'url' => $project->url(),
                'disabled' => $project->isDisabled(),
                'live_version_id' => $project->live_version_id,
            ],
            'versions' => $project->versions()->with('user')->orderByDesc('number')->get()->map($this->version(...)),
        ]);
    }

    public function makeLive(Project $project, Version $version, Publisher $publisher): RedirectResponse
    {
        $publisher->makeLive($version);
        Inertia::flash('success', $project->isDisabled()
            ? "Version {$version->number} will be shown when you enable the project."
            : "Version {$version->number} is live now.");

        return back();
    }

    public function disable(Project $project, Publisher $publisher): RedirectResponse
    {
        $publisher->disable($project);
        Inertia::flash('success', "{$project->name} is disabled. Its link is off.");

        return back();
    }

    public function enable(Project $project, Publisher $publisher): RedirectResponse
    {
        $publisher->enable($project);
        Inertia::flash('success', "{$project->name} is enabled. Its link works again.");

        return back();
    }

    public function destroy(Project $project, Publisher $publisher): RedirectResponse
    {
        $publisher->delete($project);
        Inertia::flash('success', "{$project->name} was deleted. Its link does not work any more.");

        // Deleted from the list: stay on the same page and search.
        $fromList = parse_url(url()->previous(), PHP_URL_PATH) !== route('projects.show', $project, false);

        return $fromList ? back() : to_route('projects.index');
    }

    /** @return array<string, mixed> */
    private function version(Version $version): array
    {
        return [
            'id' => $version->id,
            'number' => $version->number,
            'main_file' => $version->main_file,
            'files_count' => $version->files_count,
            'size_bytes' => $version->size_bytes,
            'uploaded_by' => $version->user?->name ?? 'Removed member',
            'uploaded_at' => $version->created_at->toIso8601String(),
        ];
    }
}
