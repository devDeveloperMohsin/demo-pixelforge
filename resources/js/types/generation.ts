export type GenerationStatus =
    | 'submitting'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type GenerationSize = '1024x1024' | '1536x1024' | '1024x1536';
export type GenerationQuality = 'low' | 'medium' | 'high';

export type RateKey =
    | 'input_text_tokens'
    | 'input_image_tokens'
    | 'output_tokens'
    | 'reasoning_tokens';

export type Usage = Record<RateKey, number>;

/** Money values are integer nanodollars (1e-9 USD) sent as strings. */
export type Generation = {
    id: number;
    uuid: string;
    prompt: string;
    size: GenerationSize;
    quality: GenerationQuality;
    reference_images: string[];
    status: GenerationStatus;
    submit_attempts: number;
    image_url: string | null;
    image_expired: boolean;
    error_code: string | null;
    error_message: string | null;
    estimated_charge_nano: string | null;
    max_charge_nano: string | null;
    charged_nano: string | null;
    provider_cost_nano: string | null;
    markup_bps: number;
    usage: Usage | null;
    rates: Record<RateKey, string> | null;
    created_at: string;
    started_at: string | null;
    completed_at: string | null;
};

export type Paginated<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type Pricing = {
    rates: Record<RateKey, string>;
    tokens: {
        characters_per_text_token: number;
        text_token_variance: number;
        per_reference_image: number;
        output: Record<GenerationQuality, Record<GenerationSize, number>>;
        reasoning: Record<GenerationQuality, { min: number; max: number }>;
    };
};

export type Billing = {
    balance_nano: string;
    available_nano: string;
};
