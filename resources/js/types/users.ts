export type RoleOption = { id: number; name: string };

export type ManagedUser = {
    id: number;
    name: string;
    email: string;
    role: RoleOption;
    language: string;
    status: 'active' | 'invited' | 'disabled';
    two_factor: boolean;
    last_login_at: string | null;
    can: { update: boolean; delete: boolean; resend: boolean };
    invitation_url: string | null;
};
