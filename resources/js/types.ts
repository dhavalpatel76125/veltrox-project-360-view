export type User = { id: number; name: string; is_admin: boolean };

export type Version = {
    id: number;
    number: number;
    main_file: string;
    files_count: number;
    size_bytes: number;
    uploaded_by: string;
    uploaded_at: string;
};

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: { user: User };
        flashDataType: { success?: string };
    }
}
