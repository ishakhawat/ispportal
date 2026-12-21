/** A staff member as listed on Admin › Staff. */
export type StaffRow = {
    id: number;
    name: string;
    email: string;
    role: { id: number; name: string } | null;
    region: { id: number; name: string } | null;
    is_active: boolean;
    two_factor: boolean;
    can_edit: boolean;
};

/** A role this user may hand out. */
export type AssignableRole = {
    id: number;
    name: string;
    needsRegion: boolean;
};

export type RegionOption = {
    id: number;
    name: string;
};

/** A status with its words and badge colour, as the server sends it. */
export type StatusValue = {
    value: string;
    label: string;
    tone: 'success' | 'warning' | 'info' | 'danger' | 'neutral';
};

/** A customer's KYC record: the NID is masked, images are private links. */
export type CustomerKyc = {
    nid: string | null;
    documents: { key: string; label: string; url: string | null }[];
    verified_at: string | null;
    verified_by: string | null;
};
