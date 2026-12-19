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
