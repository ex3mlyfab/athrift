import { Head, Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ArrowRight,
    CheckCircle2,
    ChevronDown,
    Landmark,
    Mail,
    MapPin,
    Phone,
    PiggyBank,
    HandCoins,
    Scale,
    ShieldCheck,
    ShoppingBasket,
    Sparkles,
    Star,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { login, register } from '@/routes';
import type { LandingContent } from '@/types/landing';

interface SharedProps {
    name: string;
    auth: {
        user: { name: string } | null;
    };
    [key: string]: unknown;
}

const FEATURE_ICONS: Record<string, LucideIcon> = {
    'piggy-bank': PiggyBank,
    'hand-coins': HandCoins,
    'shopping-basket': ShoppingBasket,
    scale: Scale,
    'shield-check': ShieldCheck,
    'chart-line': TrendingUp,
    users: Users,
    wallet: Wallet,
    sparkles: Sparkles,
    landmark: Landmark,
};

const NAV_LINKS = [
    { label: 'Features', href: '#features' },
    { label: 'How it works', href: '#how-it-works' },
    { label: 'Members', href: '#testimonials' },
    { label: 'FAQ', href: '#faq' },
];

const primaryCta =
    'inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-indigo-600 px-6 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-indigo-700 active:scale-[0.98] active:bg-indigo-800 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none';

const secondaryCta =
    'inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-6 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-50 active:scale-[0.98] focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:hover:bg-slate-900';

function CtaLink({
    href,
    className,
    children,
}: {
    href: string;
    className: string;
    children: React.ReactNode;
}) {
    if (href.startsWith('/')) {
        return (
            <Link href={href} className={className}>
                {children}
            </Link>
        );
    }

    if (!/^https?:\/\//.test(href)) {
        return null;
    }

    return (
        <a
            href={href}
            className={className}
            rel="noreferrer noopener"
            target="_blank"
        >
            {children}
        </a>
    );
}

function SectionHeading({
    eyebrow,
    title,
    description,
}: {
    eyebrow: string;
    title: string;
    description?: string;
}) {
    return (
        <div className="mx-auto max-w-2xl text-center">
            <p className="text-xs font-semibold tracking-widest text-indigo-700 uppercase dark:text-indigo-300">
                {eyebrow}
            </p>
            <h2 className="mt-3 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl dark:text-white">
                {title}
            </h2>
            {description && (
                <p className="mt-4 text-base leading-relaxed text-slate-600 dark:text-slate-300">
                    {description}
                </p>
            )}
        </div>
    );
}

export default function Landing({ landing }: { landing: LandingContent }) {
    const { name, auth } = usePage<SharedProps>().props;
    const stats = landing.stats ?? [];
    const features = landing.features ?? [];
    const steps = landing.steps ?? [];
    const testimonials = landing.testimonials ?? [];
    const faqs = landing.faqs ?? [];

    return (
        <>
            <Head title={landing.meta_title ?? name}>
                {landing.meta_description && (
                    <meta
                        name="description"
                        content={landing.meta_description}
                    />
                )}
            </Head>

            <a
                href="#main"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-indigo-600 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
            >
                Skip to content
            </a>

            <div className="min-h-screen bg-white text-slate-900 dark:bg-slate-950 dark:text-slate-100">
                {/* ── Header ─────────────────────────────────────────── */}
                <header className="sticky top-0 z-50 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90">
                    <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                        <Link
                            href="/"
                            className="flex items-center gap-2.5"
                            aria-label={`${name} home`}
                        >
                            <AppLogoIcon className="size-8 fill-indigo-600 dark:fill-indigo-400" />
                            <span className="text-lg font-bold tracking-tight">
                                {name}
                            </span>
                        </Link>

                        <nav
                            className="hidden items-center gap-1 lg:flex"
                            aria-label="Landing sections"
                        >
                            {NAV_LINKS.map((link) => (
                                <a
                                    key={link.href}
                                    href={link.href}
                                    className="rounded-md px-3 py-2 text-sm font-medium text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-900 dark:hover:text-white"
                                >
                                    {link.label}
                                </a>
                            ))}
                        </nav>

                        <div className="flex items-center gap-2">
                            {auth.user ? (
                                <Link
                                    href="/portal/dashboard"
                                    className={primaryCta}
                                >
                                    Dashboard
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={login()}
                                        className="hidden rounded-md px-3 py-2 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-100 hover:text-slate-900 sm:inline-flex dark:text-slate-200 dark:hover:bg-slate-900 dark:hover:text-white"
                                    >
                                        Log in
                                    </Link>
                                    <Link
                                        href={register()}
                                        className={primaryCta}
                                    >
                                        Get started
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </header>

                <main id="main">
                    {/* ── Hero ───────────────────────────────────────── */}
                    <section className="overflow-hidden border-b border-slate-200 dark:border-slate-800">
                        <div className="mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-2 lg:px-8 lg:py-24">
                            <div>
                                {landing.hero_eyebrow && (
                                    <span className="inline-flex items-center rounded-full border border-indigo-200 bg-indigo-50 px-4 py-1.5 text-xs font-semibold tracking-wide text-indigo-700 uppercase dark:border-indigo-900 dark:bg-indigo-950 dark:text-indigo-300">
                                        {landing.hero_eyebrow}
                                    </span>
                                )}

                                <h1 className="mt-6 text-4xl leading-[1.08] font-bold tracking-tight text-slate-900 sm:text-5xl lg:text-6xl dark:text-white">
                                    {landing.hero_headline}
                                </h1>

                                {landing.hero_subheadline && (
                                    <p className="mt-6 max-w-xl text-lg leading-relaxed text-slate-600 dark:text-slate-300">
                                        {landing.hero_subheadline}
                                    </p>
                                )}

                                <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                                    <CtaLink
                                        href={landing.primary_cta_url}
                                        className={primaryCta}
                                    >
                                        {landing.primary_cta_label}
                                        <ArrowRight className="size-4" />
                                    </CtaLink>

                                    {landing.secondary_cta_label &&
                                        landing.secondary_cta_url && (
                                            <CtaLink
                                                href={landing.secondary_cta_url}
                                                className={secondaryCta}
                                            >
                                                {landing.secondary_cta_label}
                                            </CtaLink>
                                        )}
                                </div>

                                {landing.hero_note && (
                                    <p className="mt-6 flex items-start gap-2 text-sm text-slate-600 dark:text-slate-400">
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                        {landing.hero_note}
                                    </p>
                                )}
                            </div>

                            {/* Product preview panel */}
                            <div className="relative">
                                <div className="rounded-3xl border border-slate-800 bg-slate-900 p-6 text-white shadow-xl sm:p-8">
                                    <div className="flex items-start justify-between">
                                        <div>
                                            <p className="text-sm font-medium text-slate-300">
                                                Total savings
                                            </p>
                                            <p className="mt-1 text-3xl font-bold tracking-tight">
                                                ₦1,284,500
                                            </p>
                                        </div>
                                        <span className="inline-flex items-center gap-1 rounded-full border border-emerald-700 bg-emerald-950 px-3 py-1 text-xs font-semibold text-emerald-300">
                                            <TrendingUp className="size-3.5" />
                                            +8.2%
                                        </span>
                                    </div>

                                    <div
                                        className="mt-8 flex h-36 items-end gap-2"
                                        aria-hidden="true"
                                    >
                                        {[38, 52, 34, 64, 58, 78, 96].map(
                                            (height, index) => (
                                                <div
                                                    key={index}
                                                    className={`flex-1 rounded-t-md ${
                                                        index === 6
                                                            ? 'bg-emerald-400'
                                                            : 'bg-indigo-500'
                                                    }`}
                                                    style={{
                                                        height: `${height}%`,
                                                    }}
                                                />
                                            ),
                                        )}
                                    </div>
                                    <div className="mt-2 flex justify-between text-[10px] font-medium tracking-wide text-slate-400 uppercase">
                                        <span>Mon</span>
                                        <span>Tue</span>
                                        <span>Wed</span>
                                        <span>Thu</span>
                                        <span>Fri</span>
                                        <span>Sat</span>
                                        <span>Sun</span>
                                    </div>

                                    <div className="mt-8 grid grid-cols-2 gap-3">
                                        <div className="rounded-xl border border-slate-700 bg-slate-800/60 p-4">
                                            <p className="text-xs font-medium text-slate-300">
                                                Active loans
                                            </p>
                                            <p className="mt-1 text-lg font-bold">
                                                ₦250,000
                                            </p>
                                        </div>
                                        <div className="rounded-xl border border-slate-700 bg-slate-800/60 p-4">
                                            <p className="text-xs font-medium text-slate-300">
                                                Wallet balance
                                            </p>
                                            <p className="mt-1 text-lg font-bold">
                                                ₦86,400
                                            </p>
                                        </div>
                                    </div>

                                    <div className="mt-6 flex items-center gap-2 border-t border-slate-800 pt-4 text-sm font-medium text-emerald-300">
                                        <CheckCircle2 className="size-4" />
                                        Ledger balanced · reconciled today
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* ── Stats ──────────────────────────────────────── */}
                    {stats.length > 0 && (
                        <section
                            className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8"
                            aria-label="Platform statistics"
                        >
                            <div className="mt-10 grid grid-cols-2 gap-6 rounded-2xl bg-slate-950 px-6 py-8 sm:grid-cols-4 sm:px-10 dark:border dark:border-slate-800">
                                {stats.map((stat) => (
                                    <div key={stat.label}>
                                        <p className="text-2xl font-bold tracking-tight text-white sm:text-3xl">
                                            {stat.value}
                                        </p>
                                        <p className="mt-1 text-sm text-slate-300">
                                            {stat.label}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    {/* ── Features ───────────────────────────────────── */}
                    <section
                        id="features"
                        className="scroll-mt-20 py-20 sm:py-24"
                    >
                        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                            <SectionHeading
                                eyebrow="Everything in one place"
                                title="A cooperative platform, not a pile of tools"
                                description="Savings, lending, commerce, and accounting stay in sync because they run on the same ledger."
                            />

                            <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                                {features.map((feature) => {
                                    const Icon =
                                        FEATURE_ICONS[feature.icon] ??
                                        ShieldCheck;

                                    return (
                                        <div
                                            key={feature.title}
                                            className="rounded-xl border border-slate-200 bg-white p-6 transition-colors hover:border-indigo-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-500"
                                        >
                                            <div className="flex size-11 items-center justify-center rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                                <Icon className="size-5" />
                                            </div>
                                            <h3 className="mt-4 text-lg font-semibold text-slate-900 dark:text-white">
                                                {feature.title}
                                            </h3>
                                            <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                                {feature.description}
                                            </p>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </section>

                    {/* ── How it works ───────────────────────────────── */}
                    {steps.length > 0 && (
                        <section
                            id="how-it-works"
                            className="scroll-mt-20 border-y border-slate-200 bg-slate-50 py-20 sm:py-24 dark:border-slate-800 dark:bg-slate-900/40"
                        >
                            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                                <SectionHeading
                                    eyebrow="Getting started"
                                    title="Three steps to member benefits"
                                />

                                <div className="mt-12 grid gap-6 md:grid-cols-3">
                                    {steps.map((step, index) => (
                                        <div
                                            key={step.title}
                                            className="rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-950"
                                        >
                                            <span className="flex size-10 items-center justify-center rounded-full bg-indigo-600 text-sm font-bold text-white">
                                                {index + 1}
                                            </span>
                                            <h3 className="mt-4 text-lg font-semibold text-slate-900 dark:text-white">
                                                {step.title}
                                            </h3>
                                            <p className="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                                {step.description}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </section>
                    )}

                    {/* ── Testimonials ───────────────────────────────── */}
                    {testimonials.length > 0 && (
                        <section
                            id="testimonials"
                            className="scroll-mt-20 py-20 sm:py-24"
                        >
                            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                                <SectionHeading
                                    eyebrow="Member stories"
                                    title="Trusted by the people who use it"
                                />

                                <div className="mt-12 grid gap-6 md:grid-cols-3">
                                    {testimonials.map((testimonial) => (
                                        <figure
                                            key={testimonial.name}
                                            className="flex flex-col rounded-xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900"
                                        >
                                            <div
                                                className="flex gap-0.5"
                                                role="img"
                                                aria-label="Rated 5 out of 5"
                                            >
                                                {Array.from({
                                                    length: 5,
                                                }).map((_, index) => (
                                                    <Star
                                                        key={index}
                                                        className="size-4 fill-amber-400 text-amber-400"
                                                    />
                                                ))}
                                            </div>
                                            <blockquote className="mt-4 flex-1 text-sm leading-relaxed text-slate-700 dark:text-slate-300">
                                                “{testimonial.quote}”
                                            </blockquote>
                                            <figcaption className="mt-6 border-t border-slate-200 pt-4 dark:border-slate-800">
                                                <p className="text-sm font-semibold text-slate-900 dark:text-white">
                                                    {testimonial.name}
                                                </p>
                                                <p className="text-sm text-slate-600 dark:text-slate-400">
                                                    {testimonial.role}
                                                </p>
                                            </figcaption>
                                        </figure>
                                    ))}
                                </div>
                            </div>
                        </section>
                    )}

                    {/* ── FAQ ────────────────────────────────────────── */}
                    {faqs.length > 0 && (
                        <section
                            id="faq"
                            className="scroll-mt-20 border-t border-slate-200 bg-slate-50 py-20 sm:py-24 dark:border-slate-800 dark:bg-slate-900/40"
                        >
                            <div className="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                                <SectionHeading
                                    eyebrow="Answers"
                                    title="Frequently asked questions"
                                />

                                <div className="mt-10 space-y-3">
                                    {faqs.map((faq) => (
                                        <details
                                            key={faq.question}
                                            className="group rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-950"
                                        >
                                            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 text-base font-semibold text-slate-900 marker:content-none dark:text-white">
                                                {faq.question}
                                                <ChevronDown className="size-5 shrink-0 text-slate-500 transition-transform group-open:rotate-180 dark:text-slate-400" />
                                            </summary>
                                            <p className="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                                {faq.answer}
                                            </p>
                                        </details>
                                    ))}
                                </div>
                            </div>
                        </section>
                    )}

                    {/* ── Final CTA ──────────────────────────────────── */}
                    <section className="mx-auto max-w-7xl px-4 py-20 sm:px-6 sm:py-24 lg:px-8">
                        <div className="rounded-3xl bg-indigo-600 px-6 py-12 sm:px-12 sm:py-16">
                            <div className="flex flex-col items-start justify-between gap-8 lg:flex-row lg:items-center">
                                <div className="max-w-2xl">
                                    <h2 className="text-3xl font-bold tracking-tight text-white sm:text-4xl">
                                        Ready to make your money work harder?
                                    </h2>
                                    <p className="mt-3 text-base leading-relaxed text-indigo-100">
                                        Join your cooperative on {name} and get
                                        savings, loans, and commerce in one
                                        member-owned account.
                                    </p>
                                </div>
                                <div className="flex flex-col gap-3 sm:flex-row">
                                    <CtaLink
                                        href={landing.primary_cta_url}
                                        className="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-white px-6 text-sm font-semibold text-indigo-700 transition-colors hover:bg-indigo-50 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-indigo-600 focus-visible:outline-none active:scale-[0.98]"
                                    >
                                        {landing.primary_cta_label}
                                        <ArrowRight className="size-4" />
                                    </CtaLink>
                                    {landing.secondary_cta_label &&
                                        landing.secondary_cta_url && (
                                            <CtaLink
                                                href={landing.secondary_cta_url}
                                                className="inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-indigo-300 px-6 text-sm font-semibold text-white transition-colors hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-indigo-600 focus-visible:outline-none active:scale-[0.98]"
                                            >
                                                {landing.secondary_cta_label}
                                            </CtaLink>
                                        )}
                                </div>
                            </div>
                        </div>
                    </section>
                </main>

                {/* ── Footer ─────────────────────────────────────────── */}
                <footer className="border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950">
                    <div className="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-4 lg:px-8">
                        <div className="lg:col-span-2">
                            <div className="flex items-center gap-2.5">
                                <AppLogoIcon className="size-8 fill-indigo-600 dark:fill-indigo-400" />
                                <span className="text-lg font-bold tracking-tight">
                                    {name}
                                </span>
                            </div>
                            <p className="mt-3 max-w-md text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                                Member-owned cooperative finance. Savings,
                                loans, and commerce reconciled on one ledger.
                            </p>
                        </div>

                        <div>
                            <h3 className="text-xs font-semibold tracking-widest text-slate-900 uppercase dark:text-white">
                                Explore
                            </h3>
                            <ul className="mt-4 space-y-2 text-sm">
                                {NAV_LINKS.map((link) => (
                                    <li key={link.href}>
                                        <a
                                            href={link.href}
                                            className="text-slate-600 transition-colors hover:text-indigo-700 dark:text-slate-400 dark:hover:text-indigo-300"
                                        >
                                            {link.label}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>

                        <div>
                            <h3 className="text-xs font-semibold tracking-widest text-slate-900 uppercase dark:text-white">
                                Contact
                            </h3>
                            <ul className="mt-4 space-y-3 text-sm">
                                {landing.contact_email && (
                                    <li>
                                        <a
                                            href={`mailto:${landing.contact_email}`}
                                            className="flex items-center gap-2 text-slate-600 transition-colors hover:text-indigo-700 dark:text-slate-400 dark:hover:text-indigo-300"
                                        >
                                            <Mail className="size-4 shrink-0" />
                                            {landing.contact_email}
                                        </a>
                                    </li>
                                )}
                                {landing.contact_phone && (
                                    <li>
                                        <a
                                            href={`tel:${landing.contact_phone.replace(/\s+/g, '')}`}
                                            className="flex items-center gap-2 text-slate-600 transition-colors hover:text-indigo-700 dark:text-slate-400 dark:hover:text-indigo-300"
                                        >
                                            <Phone className="size-4 shrink-0" />
                                            {landing.contact_phone}
                                        </a>
                                    </li>
                                )}
                                {landing.contact_address && (
                                    <li className="flex items-start gap-2 text-slate-600 dark:text-slate-400">
                                        <MapPin className="mt-0.5 size-4 shrink-0" />
                                        {landing.contact_address}
                                    </li>
                                )}
                            </ul>
                        </div>
                    </div>

                    <div className="border-t border-slate-200 dark:border-slate-800">
                        <div className="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-6 text-sm text-slate-600 sm:flex-row sm:px-6 lg:px-8 dark:text-slate-400">
                            <p>
                                © {new Date().getFullYear()} {name}. All rights
                                reserved.
                            </p>
                            <div className="flex items-center gap-4">
                                <Link
                                    href={login()}
                                    className="font-medium text-slate-700 transition-colors hover:text-indigo-700 dark:text-slate-300 dark:hover:text-indigo-300"
                                >
                                    Member login
                                </Link>
                                <Link
                                    href={register()}
                                    className="font-medium text-slate-700 transition-colors hover:text-indigo-700 dark:text-slate-300 dark:hover:text-indigo-300"
                                >
                                    Create account
                                </Link>
                            </div>
                        </div>
                    </div>
                </footer>
            </div>
        </>
    );
}
