<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Editable marketing content for the public landing page.
 *
 * @property int $id
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $hero_eyebrow
 * @property string $hero_headline
 * @property string|null $hero_subheadline
 * @property string $primary_cta_label
 * @property string $primary_cta_url
 * @property string|null $secondary_cta_label
 * @property string|null $secondary_cta_url
 * @property string|null $hero_note
 * @property list<array{value: string, label: string}>|null $stats
 * @property list<array{icon: string, title: string, description: string}>|null $features
 * @property list<array{title: string, description: string}>|null $steps
 * @property list<array{quote: string, name: string, role: string}>|null $testimonials
 * @property list<array{question: string, answer: string}>|null $faqs
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $contact_address
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LandingPage extends Model
{
    protected $fillable = [
        'meta_title',
        'meta_description',
        'hero_eyebrow',
        'hero_headline',
        'hero_subheadline',
        'primary_cta_label',
        'primary_cta_url',
        'secondary_cta_label',
        'secondary_cta_url',
        'hero_note',
        'stats',
        'features',
        'steps',
        'testimonials',
        'faqs',
        'contact_email',
        'contact_phone',
        'contact_address',
    ];

    protected function casts(): array
    {
        return [
            'stats' => 'array',
            'features' => 'array',
            'steps' => 'array',
            'testimonials' => 'array',
            'faqs' => 'array',
        ];
    }

    /**
     * The published landing page, or the shipped defaults when none is stored yet.
     */
    public static function current(): self
    {
        return static::query()->oldest('id')->first() ?? new self(self::defaults());
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'meta_title' => 'Cooperative Savings, Loans & Marketplace',
            'meta_description' => 'Athrift is the member-owned platform for cooperative savings, affordable loans, and everyday commerce — all reconciled in one ledger.',
            'hero_eyebrow' => 'Member-owned cooperative finance',
            'hero_headline' => 'Grow your money with a cooperative that works for you',
            'hero_subheadline' => 'Save consistently, borrow affordably, and shop everyday essentials at member prices. Every naira is tracked in a double-entry ledger, so your balance is always the real balance.',
            'primary_cta_label' => 'Open your account',
            'primary_cta_url' => '/register',
            'secondary_cta_label' => 'Member login',
            'secondary_cta_url' => '/portal/login',
            'hero_note' => 'Built for cooperatives that manage savings, loans, and commerce side by side.',
            'stats' => [
                ['value' => '₦2.4B+', 'label' => 'Savings under management'],
                ['value' => '12,000+', 'label' => 'Members served'],
                ['value' => '98%', 'label' => 'Loan repayment rate'],
                ['value' => '24/7', 'label' => 'Portal access'],
            ],
            'features' => [
                [
                    'icon' => 'piggy-bank',
                    'title' => 'Savings that compound',
                    'description' => 'Pick a plan, automate contributions, and watch recurring debits build a balance you can rely on.',
                ],
                [
                    'icon' => 'hand-coins',
                    'title' => 'Fair, transparent loans',
                    'description' => 'Apply in the portal, track approval stages, and repay on a schedule you can see from day one.',
                ],
                [
                    'icon' => 'shopping-basket',
                    'title' => 'Member marketplace',
                    'description' => 'Buy essentials and pay with savings or an approved loan at prices reserved for cooperative members.',
                ],
                [
                    'icon' => 'scale',
                    'title' => 'Ledger-backed accuracy',
                    'description' => 'Every deposit, loan, sale, and refund posts through double-entry accounting that always balances.',
                ],
                [
                    'icon' => 'shield-check',
                    'title' => 'Security by default',
                    'description' => 'Two-factor authentication, passkeys, granular roles, and a full audit trail on every action.',
                ],
                [
                    'icon' => 'chart-line',
                    'title' => 'Reports that make sense',
                    'description' => 'Trial balance, income statement, and balance sheet are generated from live ledger data, not spreadsheets.',
                ],
            ],
            'steps' => [
                [
                    'title' => 'Become a member',
                    'description' => 'Create your account and complete KYC verification with your cooperative records.',
                ],
                [
                    'title' => 'Build your savings',
                    'description' => 'Choose a savings plan and set up automated contributions that fit your pay cycle.',
                ],
                [
                    'title' => 'Borrow and shop',
                    'description' => 'Access affordable loans and member-only pricing whenever you need them.',
                ],
            ],
            'testimonials' => [
                [
                    'quote' => 'My contributions post the same day, and I can see exactly how my balance is growing. No more end-of-month guesswork.',
                    'name' => 'Amaka O.',
                    'role' => 'Member since 2022',
                ],
                [
                    'quote' => 'The loan process was clear from application to disbursement. I knew every step and every repayment date.',
                    'name' => 'Tunde A.',
                    'role' => 'Small business owner',
                ],
                [
                    'quote' => 'Buying stock through the cooperative marketplace saved us real money, and the receipts reconcile perfectly.',
                    'name' => 'Grace E.',
                    'role' => 'Cooperative treasurer',
                ],
            ],
            'faqs' => [
                [
                    'question' => 'Who can join Athrift?',
                    'answer' => 'Members of a participating cooperative can register through the portal. Complete your profile and KYC verification to activate savings, loans, and marketplace access.',
                ],
                [
                    'question' => 'How are my savings protected?',
                    'answer' => 'Every contribution is recorded in a double-entry ledger and reconciled daily. Role-based access and a full audit trail control who can touch member funds.',
                ],
                [
                    'question' => 'How long does a loan take?',
                    'answer' => 'Applications are reviewed by your cooperative’s loan officers. You can follow approval, disbursement, and repayment status from your member dashboard.',
                ],
                [
                    'question' => 'Can I shop with my savings?',
                    'answer' => 'You can pay for marketplace orders from your wallet balance or with an approved loan, depending on your cooperative’s policy.',
                ],
                [
                    'question' => 'Can administrators run the cooperative from Athrift?',
                    'answer' => 'Yes. Admins manage members, savings plans, loans, inventory, accounting, and reporting from a single console with granular permissions.',
                ],
            ],
            'contact_email' => 'support@athrift.coop',
            'contact_phone' => '+234 800 000 0000',
            'contact_address' => 'Cooperative House, 12 Marina Road, Lagos Island, Lagos',
        ];
    }
}
