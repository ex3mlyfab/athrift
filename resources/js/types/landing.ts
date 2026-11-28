export interface LandingStat {
    value: string;
    label: string;
}

export interface LandingFeature {
    icon: string;
    title: string;
    description: string;
}

export interface LandingStep {
    title: string;
    description: string;
}

export interface LandingTestimonial {
    quote: string;
    name: string;
    role: string;
}

export interface LandingFaq {
    question: string;
    answer: string;
}

export interface LandingContent {
    meta_title: string | null;
    meta_description: string | null;
    hero_eyebrow: string | null;
    hero_headline: string;
    hero_subheadline: string | null;
    primary_cta_label: string;
    primary_cta_url: string;
    secondary_cta_label: string | null;
    secondary_cta_url: string | null;
    hero_note: string | null;
    stats: LandingStat[] | null;
    features: LandingFeature[] | null;
    steps: LandingStep[] | null;
    testimonials: LandingTestimonial[] | null;
    faqs: LandingFaq[] | null;
    contact_email: string | null;
    contact_phone: string | null;
    contact_address: string | null;
}
