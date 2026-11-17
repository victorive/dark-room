export type MoneyAmount = {
    display: string;
    exact: string;
};

export type GenerationStatus =
    | 'pending_submission'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed'
    | 'rejected';

export type DisplayStatus = 'queued' | 'processing' | 'succeeded' | 'failed';

export type Generation = {
    id: string;
    status: GenerationStatus;
    display_status: DisplayStatus;
    status_detail: string;
    in_flight: boolean;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimated_charge: MoneyAmount;
    max_charge: MoneyAmount;
    charge: MoneyAmount | null;
    estimate_delta: string | null;
    timeline: { label: string; at: string }[];
    image_url: string | null;
    image_expired: boolean;
    image_expires_at: string | null;
    created_at: string;
    completed_at: string | null;
};

export type Quote = {
    expected_charge: MoneyAmount;
    max_charge: MoneyAmount;
    balance: string;
    affordable: boolean;
};

export type LedgerEntry = {
    id: number;
    type: 'top_up' | 'hold' | 'hold_release' | 'charge';
    label: string;
    amount: MoneyAmount;
    is_credit: boolean;
    generation_prompt: string | null;
    created_at: string;
};

export type Option = { value: string; label: string };

export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
};
