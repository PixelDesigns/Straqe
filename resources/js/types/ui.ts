export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type DateFormat = 'numeric' | 'long' | 'iso';

export type SiteFormats = {
    timezone: string;
    date: DateFormat;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type SystemCheck = {
    key: string;
    label: string;
    status: 'ok' | 'warning' | 'error';
    value: string;
    hint: string | null;
};

/** Where a lead came from (D-123), as App\Core\Leads\LeadSources keeps it. */
export type LeadSourceRow = {
    channel: string;
    source: string | null;
    medium: string | null;
    campaign: string | null;
    landing_page: string | null;
    gclid: string | null;
};

/** App\Core\Modules\ModuleOffers::all() */
export type ModuleOffer = {
    key: string;
    name: string;
    description: string;
    icon: string;
    /** On already: its box stays, to switch it off from there. */
    enabled: boolean;
    requires: string[];
};

/** App\Core\Dashboard\DashboardCard */
export type DashboardCard = {
    title: string;
    icon: string;
    value: string;
    note: string;
    url: string;
    lines: { label: string; value: string; url?: string }[];
};
