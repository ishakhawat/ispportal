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

/** The package's monthly fair use (App\Support\UsageHistory). */
export type FairUse = {
    gb: number;
    over: boolean;
    /** What they get over the limit; null when the package only notifies. */
    speed: string | null;
    resets: string;
};

/** A bill as staff and the customer see and print it (App\Support\BillDocument). */
export type BillDocument = {
    id: number;
    number: string | null;
    status: StatusValue;
    period: string;
    issued: string;
    due: string;
    subtotal: string;
    vat: string | null;
    vat_included: boolean;
    total: string;
    lines: { id: number; description: string; amount: string }[];
    payments: {
        id: number;
        method: string;
        reference: string | null;
        amount: string;
        at: string;
        /** The staff member who took cash; sent to staff only. */
        by?: string | null;
    }[];
    customer: {
        name: string;
        code: string | null;
        phone: string;
        address: string;
    };
    company: {
        name: string;
        address: string | null;
        phone: string | null;
        vat_number: string | null;
        footer: string | null;
    };
};
