import type { Option } from './auth';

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

/** What moving a package's customers to another package needs. */
export type MoveCustomers = {
    customers: number;
    /** Above this many, a second person must approve. */
    limit: number;
    /** A sentence about a request that waits, or null. */
    waiting: string | null;
    /** Where they can go; `customers` is how many of them can. */
    packages: (Option & { customers: number })[];
};

/** What staff can do to the customers they tick on the list. */
export type BulkAction = 'bulk_suspend' | 'bulk_restore' | 'bulk_sms';

/** A technician's visit, as lists show it (App\Models\FieldJob). */
export type FieldJobSummary = {
    id: number;
    type: string;
    status: StatusValue;
    technician: string | null;
    due: string | null;
    late: boolean;
};

/** The jobs card on a customer's page. */
export type CustomerJobs = {
    latest: FieldJobSummary[];
    canPlan: boolean;
    types: Option[];
    /** Chosen first: a new connection for a waiting customer, else a repair. */
    type: string;
    technicians: Option[];
};

/** Something drawn on a map. */
export type MapPoint = { key: string; latitude: number; longitude: number };

/** A line between two places on a map; broken ones are red and dotted. */
export type MapLine = {
    key: string;
    from: Omit<MapPoint, 'key'>;
    to: Omit<MapPoint, 'key'>;
    broken: boolean;
};

/** A fiber box with free ports, to connect a customer to (App\Models\FiberBox::options). */
export type FiberBoxOption = Option & {
    latitude: number | null;
    longitude: number | null;
    free: number[];
};

/** How a part of a fiber line looks: working, the one to check, or nobody knows. */
export type FiberPartState = 'ok' | 'check' | 'unknown';

/** By App\Enums\FiberFault: what to check, in words and for each part of the line. */
export type FiberGuide = Record<
    string,
    {
        advice: string;
        parts: Record<'zone' | 'main' | 'box' | 'home', FiberPartState>;
    }
>;
