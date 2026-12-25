export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type AccessLevel = 'none' | 'view' | 'manage';

export type Auth = {
    user: User;
    /** The name of their role. */
    role: string | null;
    /** area => level for the signed-in user; display only, the server checks every request. */
    access: Record<string, AccessLevel>;
};

/** A choice for a select box, as built by the PHP enums' options(). */
export type Option = {
    value: string;
    label: string;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
