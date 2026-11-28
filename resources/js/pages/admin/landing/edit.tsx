import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ExternalLink,
    Plus,
    Trash2,
} from 'lucide-react';
import type { FormEventHandler, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';
import type { LandingContent } from '@/types/landing';

const ICON_OPTIONS = [
    { value: 'piggy-bank', label: 'Piggy bank — savings' },
    { value: 'hand-coins', label: 'Hand coins — loans' },
    { value: 'shopping-basket', label: 'Shopping basket — marketplace' },
    { value: 'scale', label: 'Scale — accounting' },
    { value: 'shield-check', label: 'Shield check — security' },
    { value: 'chart-line', label: 'Chart — reporting' },
    { value: 'users', label: 'Users — membership' },
    { value: 'wallet', label: 'Wallet — balance' },
    { value: 'sparkles', label: 'Sparkles — highlights' },
    { value: 'landmark', label: 'Landmark — institution' },
];

function replaceAt<T>(items: T[], index: number, value: T): T[] {
    return items.map((item, itemIndex) => (itemIndex === index ? value : item));
}

function Card({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-xl border border-gray-200 bg-white p-6">
            <div className="mb-5 border-b border-gray-100 pb-4">
                <h2 className="text-base font-semibold text-gray-900">
                    {title}
                </h2>
                {description && (
                    <p className="mt-1 text-sm text-gray-600">{description}</p>
                )}
            </div>
            <div className="space-y-5">{children}</div>
        </section>
    );
}

function Field({
    id,
    label,
    hint,
    error,
    children,
}: {
    id?: string;
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-gray-600">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function Row({
    label,
    onRemove,
    children,
}: {
    label: string;
    onRemove: () => void;
    children: ReactNode;
}) {
    return (
        <div className="rounded-lg border border-gray-200 bg-gray-50 p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
                <span className="text-xs font-semibold tracking-wide text-gray-500 uppercase">
                    {label}
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onRemove}
                    className="text-gray-500 hover:text-red-600"
                    aria-label={`Remove ${label}`}
                >
                    <Trash2 className="size-4" />
                    <span className="sr-only">Remove</span>
                </Button>
            </div>
            <div className="space-y-3">{children}</div>
        </div>
    );
}

function EmptyState({ message }: { message: string }) {
    return (
        <p className="rounded-lg border border-dashed border-gray-300 p-4 text-center text-sm text-gray-600">
            {message}
        </p>
    );
}

export default function EditLanding({ landing }: { landing: LandingContent }) {
    const { data, setData, post, processing, errors, recentlySuccessful } =
        useForm({
            meta_title: landing.meta_title ?? '',
            meta_description: landing.meta_description ?? '',
            hero_eyebrow: landing.hero_eyebrow ?? '',
            hero_headline: landing.hero_headline,
            hero_subheadline: landing.hero_subheadline ?? '',
            primary_cta_label: landing.primary_cta_label,
            primary_cta_url: landing.primary_cta_url,
            secondary_cta_label: landing.secondary_cta_label ?? '',
            secondary_cta_url: landing.secondary_cta_url ?? '',
            hero_note: landing.hero_note ?? '',
            stats: landing.stats ?? [],
            features: landing.features ?? [],
            steps: landing.steps ?? [],
            testimonials: landing.testimonials ?? [],
            faqs: landing.faqs ?? [],
            contact_email: landing.contact_email ?? '',
            contact_phone: landing.contact_phone ?? '',
            contact_address: landing.contact_address ?? '',
        });

    const fieldErrors = errors as unknown as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post('/admin/landing', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Landing Page — Admin" />

            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <Link
                        href="/admin/settings"
                        className="text-sm font-medium text-gray-600 transition-colors hover:text-emerald-700"
                    >
                        Back to settings
                    </Link>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight text-gray-900">
                        Landing page
                    </h1>
                    <p className="mt-1 max-w-2xl text-sm text-gray-600">
                        Edit the public marketing page shown to visitors before
                        they sign in. Changes go live as soon as you save.
                    </p>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    <Button variant="outline" asChild>
                        <a href="/" target="_blank" rel="noreferrer">
                            View page
                            <ExternalLink className="size-4" />
                        </a>
                    </Button>
                    <Button
                        type="submit"
                        form="landing-form"
                        disabled={processing}
                    >
                        {processing ? 'Saving…' : 'Save changes'}
                    </Button>
                </div>
            </div>

            {hasErrors && (
                <div
                    className="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"
                    role="alert"
                >
                    <AlertTriangle className="mt-0.5 size-5 shrink-0" />
                    <p>
                        Some fields need attention. Check the highlighted fields
                        below and save again.
                    </p>
                </div>
            )}

            {recentlySuccessful && (
                <div className="mb-6 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-800">
                    <CheckCircle2 className="size-5 shrink-0" />
                    Landing page saved. The public site is up to date.
                </div>
            )}

            <form
                id="landing-form"
                onSubmit={submit}
                className="mx-auto max-w-4xl space-y-6"
            >
                <Card
                    title="Search & social"
                    description="Shown in the browser tab and search results."
                >
                    <Field
                        id="meta_title"
                        label="Meta title"
                        error={fieldErrors.meta_title}
                    >
                        <Input
                            id="meta_title"
                            value={data.meta_title}
                            onChange={(event) =>
                                setData('meta_title', event.target.value)
                            }
                            placeholder="Athrift — Cooperative Savings, Loans & Marketplace"
                        />
                    </Field>
                    <Field
                        id="meta_description"
                        label="Meta description"
                        hint="Aim for 150–160 characters."
                        error={fieldErrors.meta_description}
                    >
                        <Textarea
                            id="meta_description"
                            rows={3}
                            value={data.meta_description}
                            onChange={(event) =>
                                setData('meta_description', event.target.value)
                            }
                        />
                    </Field>
                </Card>

                <Card title="Hero" description="The first thing visitors see.">
                    <Field
                        id="hero_eyebrow"
                        label="Eyebrow badge"
                        error={fieldErrors.hero_eyebrow}
                    >
                        <Input
                            id="hero_eyebrow"
                            value={data.hero_eyebrow}
                            onChange={(event) =>
                                setData('hero_eyebrow', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="hero_headline"
                        label="Headline"
                        error={fieldErrors.hero_headline}
                    >
                        <Input
                            id="hero_headline"
                            value={data.hero_headline}
                            onChange={(event) =>
                                setData('hero_headline', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="hero_subheadline"
                        label="Subheadline"
                        error={fieldErrors.hero_subheadline}
                    >
                        <Textarea
                            id="hero_subheadline"
                            rows={3}
                            value={data.hero_subheadline}
                            onChange={(event) =>
                                setData('hero_subheadline', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id="hero_note"
                        label="Supporting note"
                        error={fieldErrors.hero_note}
                    >
                        <Input
                            id="hero_note"
                            value={data.hero_note}
                            onChange={(event) =>
                                setData('hero_note', event.target.value)
                            }
                        />
                    </Field>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="primary_cta_label"
                            label="Primary button label"
                            error={fieldErrors.primary_cta_label}
                        >
                            <Input
                                id="primary_cta_label"
                                value={data.primary_cta_label}
                                onChange={(event) =>
                                    setData(
                                        'primary_cta_label',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            id="primary_cta_url"
                            label="Primary button URL"
                            hint="Internal paths start with /."
                            error={fieldErrors.primary_cta_url}
                        >
                            <Input
                                id="primary_cta_url"
                                value={data.primary_cta_url}
                                onChange={(event) =>
                                    setData(
                                        'primary_cta_url',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            id="secondary_cta_label"
                            label="Secondary button label"
                            hint="Leave both fields empty to hide the button."
                            error={fieldErrors.secondary_cta_label}
                        >
                            <Input
                                id="secondary_cta_label"
                                value={data.secondary_cta_label}
                                onChange={(event) =>
                                    setData(
                                        'secondary_cta_label',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            id="secondary_cta_url"
                            label="Secondary button URL"
                            error={fieldErrors.secondary_cta_url}
                        >
                            <Input
                                id="secondary_cta_url"
                                value={data.secondary_cta_url}
                                onChange={(event) =>
                                    setData(
                                        'secondary_cta_url',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                </Card>

                <Card
                    title="Statistics"
                    description="A four-item band works best below the hero."
                >
                    {data.stats.length === 0 && (
                        <EmptyState message="No statistics yet. Add the first one below." />
                    )}
                    {data.stats.map((stat, index) => (
                        <Row
                            key={index}
                            label={`Stat ${index + 1}`}
                            onRemove={() =>
                                setData(
                                    'stats',
                                    data.stats.filter(
                                        (_item, itemIndex) =>
                                            itemIndex !== index,
                                    ),
                                )
                            }
                        >
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field
                                    id={`stat-value-${index}`}
                                    label="Value"
                                    error={fieldErrors[`stats.${index}.value`]}
                                >
                                    <Input
                                        id={`stat-value-${index}`}
                                        value={stat.value}
                                        onChange={(event) =>
                                            setData(
                                                'stats',
                                                replaceAt(data.stats, index, {
                                                    ...stat,
                                                    value: event.target.value,
                                                }),
                                            )
                                        }
                                        placeholder="₦2.4B+"
                                    />
                                </Field>
                                <Field
                                    id={`stat-label-${index}`}
                                    label="Label"
                                    error={fieldErrors[`stats.${index}.label`]}
                                >
                                    <Input
                                        id={`stat-label-${index}`}
                                        value={stat.label}
                                        onChange={(event) =>
                                            setData(
                                                'stats',
                                                replaceAt(data.stats, index, {
                                                    ...stat,
                                                    label: event.target.value,
                                                }),
                                            )
                                        }
                                        placeholder="Savings under management"
                                    />
                                </Field>
                            </div>
                        </Row>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setData('stats', [
                                ...data.stats,
                                { value: '', label: '' },
                            ])
                        }
                    >
                        <Plus className="size-4" />
                        Add stat
                    </Button>
                </Card>

                <Card
                    title="Features"
                    description="What the platform does, in plain language."
                >
                    {data.features.length === 0 && (
                        <EmptyState message="No features yet. Add the first one below." />
                    )}
                    {data.features.map((feature, index) => (
                        <Row
                            key={index}
                            label={`Feature ${index + 1}`}
                            onRemove={() =>
                                setData(
                                    'features',
                                    data.features.filter(
                                        (_item, itemIndex) =>
                                            itemIndex !== index,
                                    ),
                                )
                            }
                        >
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field
                                    id={`feature-icon-${index}`}
                                    label="Icon"
                                    error={
                                        fieldErrors[`features.${index}.icon`]
                                    }
                                >
                                    <select
                                        id={`feature-icon-${index}`}
                                        value={feature.icon}
                                        onChange={(event) =>
                                            setData(
                                                'features',
                                                replaceAt(
                                                    data.features,
                                                    index,
                                                    {
                                                        ...feature,
                                                        icon: event.target
                                                            .value,
                                                    },
                                                ),
                                            )
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    >
                                        {ICON_OPTIONS.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    id={`feature-title-${index}`}
                                    label="Title"
                                    error={
                                        fieldErrors[`features.${index}.title`]
                                    }
                                >
                                    <Input
                                        id={`feature-title-${index}`}
                                        value={feature.title}
                                        onChange={(event) =>
                                            setData(
                                                'features',
                                                replaceAt(
                                                    data.features,
                                                    index,
                                                    {
                                                        ...feature,
                                                        title: event.target
                                                            .value,
                                                    },
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                            <Field
                                id={`feature-description-${index}`}
                                label="Description"
                                error={
                                    fieldErrors[`features.${index}.description`]
                                }
                            >
                                <Textarea
                                    id={`feature-description-${index}`}
                                    rows={2}
                                    value={feature.description}
                                    onChange={(event) =>
                                        setData(
                                            'features',
                                            replaceAt(data.features, index, {
                                                ...feature,
                                                description: event.target.value,
                                            }),
                                        )
                                    }
                                />
                            </Field>
                        </Row>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setData('features', [
                                ...data.features,
                                {
                                    icon: 'piggy-bank',
                                    title: '',
                                    description: '',
                                },
                            ])
                        }
                    >
                        <Plus className="size-4" />
                        Add feature
                    </Button>
                </Card>

                <Card
                    title="How it works"
                    description="Short, numbered steps for new members."
                >
                    {data.steps.length === 0 && (
                        <EmptyState message="No steps yet. Add the first one below." />
                    )}
                    {data.steps.map((step, index) => (
                        <Row
                            key={index}
                            label={`Step ${index + 1}`}
                            onRemove={() =>
                                setData(
                                    'steps',
                                    data.steps.filter(
                                        (_item, itemIndex) =>
                                            itemIndex !== index,
                                    ),
                                )
                            }
                        >
                            <Field
                                id={`step-title-${index}`}
                                label="Title"
                                error={fieldErrors[`steps.${index}.title`]}
                            >
                                <Input
                                    id={`step-title-${index}`}
                                    value={step.title}
                                    onChange={(event) =>
                                        setData(
                                            'steps',
                                            replaceAt(data.steps, index, {
                                                ...step,
                                                title: event.target.value,
                                            }),
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                id={`step-description-${index}`}
                                label="Description"
                                error={
                                    fieldErrors[`steps.${index}.description`]
                                }
                            >
                                <Textarea
                                    id={`step-description-${index}`}
                                    rows={2}
                                    value={step.description}
                                    onChange={(event) =>
                                        setData(
                                            'steps',
                                            replaceAt(data.steps, index, {
                                                ...step,
                                                description: event.target.value,
                                            }),
                                        )
                                    }
                                />
                            </Field>
                        </Row>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setData('steps', [
                                ...data.steps,
                                { title: '', description: '' },
                            ])
                        }
                    >
                        <Plus className="size-4" />
                        Add step
                    </Button>
                </Card>

                <Card
                    title="Testimonials"
                    description="Member quotes with a name and role."
                >
                    {data.testimonials.length === 0 && (
                        <EmptyState message="No testimonials yet. Add the first one below." />
                    )}
                    {data.testimonials.map((testimonial, index) => (
                        <Row
                            key={index}
                            label={`Testimonial ${index + 1}`}
                            onRemove={() =>
                                setData(
                                    'testimonials',
                                    data.testimonials.filter(
                                        (_item, itemIndex) =>
                                            itemIndex !== index,
                                    ),
                                )
                            }
                        >
                            <Field
                                id={`testimonial-quote-${index}`}
                                label="Quote"
                                error={
                                    fieldErrors[`testimonials.${index}.quote`]
                                }
                            >
                                <Textarea
                                    id={`testimonial-quote-${index}`}
                                    rows={3}
                                    value={testimonial.quote}
                                    onChange={(event) =>
                                        setData(
                                            'testimonials',
                                            replaceAt(
                                                data.testimonials,
                                                index,
                                                {
                                                    ...testimonial,
                                                    quote: event.target.value,
                                                },
                                            ),
                                        )
                                    }
                                />
                            </Field>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field
                                    id={`testimonial-name-${index}`}
                                    label="Name"
                                    error={
                                        fieldErrors[
                                            `testimonials.${index}.name`
                                        ]
                                    }
                                >
                                    <Input
                                        id={`testimonial-name-${index}`}
                                        value={testimonial.name}
                                        onChange={(event) =>
                                            setData(
                                                'testimonials',
                                                replaceAt(
                                                    data.testimonials,
                                                    index,
                                                    {
                                                        ...testimonial,
                                                        name: event.target
                                                            .value,
                                                    },
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    id={`testimonial-role-${index}`}
                                    label="Role"
                                    error={
                                        fieldErrors[
                                            `testimonials.${index}.role`
                                        ]
                                    }
                                >
                                    <Input
                                        id={`testimonial-role-${index}`}
                                        value={testimonial.role}
                                        onChange={(event) =>
                                            setData(
                                                'testimonials',
                                                replaceAt(
                                                    data.testimonials,
                                                    index,
                                                    {
                                                        ...testimonial,
                                                        role: event.target
                                                            .value,
                                                    },
                                                ),
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </Row>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setData('testimonials', [
                                ...data.testimonials,
                                { quote: '', name: '', role: '' },
                            ])
                        }
                    >
                        <Plus className="size-4" />
                        Add testimonial
                    </Button>
                </Card>

                <Card
                    title="Frequently asked questions"
                    description="Answers shown in the FAQ accordion."
                >
                    {data.faqs.length === 0 && (
                        <EmptyState message="No questions yet. Add the first one below." />
                    )}
                    {data.faqs.map((faq, index) => (
                        <Row
                            key={index}
                            label={`Question ${index + 1}`}
                            onRemove={() =>
                                setData(
                                    'faqs',
                                    data.faqs.filter(
                                        (_item, itemIndex) =>
                                            itemIndex !== index,
                                    ),
                                )
                            }
                        >
                            <Field
                                id={`faq-question-${index}`}
                                label="Question"
                                error={fieldErrors[`faqs.${index}.question`]}
                            >
                                <Input
                                    id={`faq-question-${index}`}
                                    value={faq.question}
                                    onChange={(event) =>
                                        setData(
                                            'faqs',
                                            replaceAt(data.faqs, index, {
                                                ...faq,
                                                question: event.target.value,
                                            }),
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                id={`faq-answer-${index}`}
                                label="Answer"
                                error={fieldErrors[`faqs.${index}.answer`]}
                            >
                                <Textarea
                                    id={`faq-answer-${index}`}
                                    rows={3}
                                    value={faq.answer}
                                    onChange={(event) =>
                                        setData(
                                            'faqs',
                                            replaceAt(data.faqs, index, {
                                                ...faq,
                                                answer: event.target.value,
                                            }),
                                        )
                                    }
                                />
                            </Field>
                        </Row>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setData('faqs', [
                                ...data.faqs,
                                { question: '', answer: '' },
                            ])
                        }
                    >
                        <Plus className="size-4" />
                        Add question
                    </Button>
                </Card>

                <Card
                    title="Contact details"
                    description="Shown in the landing page footer."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="contact_email"
                            label="Email"
                            error={fieldErrors.contact_email}
                        >
                            <Input
                                id="contact_email"
                                type="email"
                                value={data.contact_email}
                                onChange={(event) =>
                                    setData('contact_email', event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id="contact_phone"
                            label="Phone"
                            error={fieldErrors.contact_phone}
                        >
                            <Input
                                id="contact_phone"
                                value={data.contact_phone}
                                onChange={(event) =>
                                    setData('contact_phone', event.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <Field
                        id="contact_address"
                        label="Address"
                        error={fieldErrors.contact_address}
                    >
                        <Textarea
                            id="contact_address"
                            rows={2}
                            value={data.contact_address}
                            onChange={(event) =>
                                setData('contact_address', event.target.value)
                            }
                        />
                    </Field>
                </Card>

                <div className="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-sm text-gray-600">
                        Changes are visible to visitors immediately after
                        saving.
                    </p>
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Saving…' : 'Save changes'}
                    </Button>
                </div>
            </form>
        </>
    );
}

EditLanding.layout = (page: any) => (
    <AdminLayout title="Landing Page">{page}</AdminLayout>
);
