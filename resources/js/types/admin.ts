import type { Option } from './auth';

/** A staff member as listed on Admin › Staff. */
export type StaffRow = {
    id: number;
    name: string;
    email: string;
    role: { id: number; name: string } | null;
    region: { id: number; name: string } | null;
    /** Their region, all regions or own customers; null without a role. */
    works_in: string | null;
    /** Null for someone who never signed in. */
    last_sign_in: string | null;
    is_active: boolean;
    two_factor: boolean;
    can_edit: boolean;
};

/** A role this user may hand out. */
export type AssignableRole = {
    id: number;
    name: string;
    needsRegion: boolean;
    is_owner: boolean;
    manages: string[];
    views: string[];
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

/** A package as one line of Admin › Packages. */
export type PackageRow = {
    id: number;
    name: string;
    type: string;
    status: 'active' | 'hidden' | 'archived';
    mbps: number;
    price: string;
    reseller_price: string | null;
    /** Only those the viewer may see. */
    customers: number;
    /** What is special about it; empty for a plain package. */
    facts: {
        kind:
            | 'price'
            | 'staff'
            | 'place'
            | 'upload'
            | 'burst'
            | 'night'
            | 'limit';
        text: string;
    }[];
};

/** One line of "Do now": on the dashboard and behind the bell. */
export type AttentionItem = {
    /** The line itself, and the date of the newest thing behind it: together they tell the bell what is new. */
    key: string;
    mark: string;
    kind:
        | 'outage'
        | 'router'
        | 'upstream'
        | 'server'
        | 'refund'
        | 'approval'
        | 'ticket'
        | 'nid'
        | 'job'
        | 'bill'
        | 'suspended';
    title: string;
    text: string;
    tone: StatusValue['tone'];
    url: string | null;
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
    kind: 'installation' | 'repair' | 'other';
    status: StatusValue;
    technician: string | null;
    due: string | null;
    late: boolean;
};

/** A visit with its plan and what was done: the jobs list and the job page. */
export type FieldJobDetails = FieldJobSummary & {
    /** The heading it stands under in the list. */
    day: { title: string; date: string | null };
    days_late: number;
    due_on: string | null;
    note: string | null;
    result: string | null;
};

/** Someone who can be sent, with their open jobs per date ('' is any day). */
export type Technician = Option & { busy: Record<string, number> };

/** The jobs card on a customer's page. */
export type CustomerJobs = {
    latest: FieldJobSummary[];
    canPlan: boolean;
    types: Option[];
    /** Chosen first: a new connection for a waiting customer, else a repair. */
    type: string;
    technicians: Technician[];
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

/** One card in Settings › Payment methods. */
export type PaymentMethod = {
    gateway: 'bkash' | 'nagad' | 'sslcommerz' | 'cash';
    label: string;
    description: string;
    online: boolean;
    enabled: boolean;
    mode: string;
    callback_url: string | null;
    /** Only whether each key is saved, never its value. */
    fields: {
        key: string;
        label: string;
        multiline: boolean;
        is_set: boolean;
    }[];
};

/** A MikroTik router on the Network & bandwidth page. Never its password or RADIUS secret. */
export type RouterRow = {
    id: number;
    name: string;
    pop: { id: number; name: string };
    connection: { value: string; label: string };
    host: string;
    port: number;
    api: string;
    username: string;
    verify_tls: boolean;
    dns_servers: string | null;
    status: {
        value: 'unknown' | 'online' | 'high_load' | 'unreachable';
        label: string;
        tone: string;
    };
    /** Why it could not be read. */
    problem: string | null;
    version: string | null;
    model: string | null;
    cpu_load: number | null;
    sessions: number | null;
    checked: string | null;
};

/** A way the portal and a router reach each other. */
export type RouterConnection = Option & {
    hint: string;
    /** Fields still empty in Network settings. */
    missing: string[];
};

/** This server's addresses, from Network settings. */
export type NetworkSettings = {
    portal_address: string | null;
    radius_address: string | null;
    public_address: string | null;
    wireguard_address: string | null;
    wireguard_port: number;
    wireguard_public_key: string | null;
};

export type RouterStep = 'details' | 'commands' | 'check';
