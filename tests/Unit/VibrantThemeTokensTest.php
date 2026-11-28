<?php

$themeCss = file_get_contents(__DIR__.'/../../resources/css/app.css');

test('light mode uses a saturated indigo primary', function () use ($themeCss) {
    expect($themeCss)->toContain('--primary: #4f46e5;');
});

test('secondary text on light surfaces stays WCAG AA legible', function () use ($themeCss) {
    expect($themeCss)->toContain('--muted-foreground: #475569;');
});

test('dark mode pairs a deep slate surface with a lighter primary', function () use ($themeCss) {
    expect($themeCss)->toContain('--background: #020617;')
        ->toContain('--primary: #6366f1;');
});

test('success and warning are first-class theme colors in both themes', function () use ($themeCss) {
    expect($themeCss)->toContain('--success: #059669;')
        ->toContain('--warning: #d97706;')
        ->toContain('--success: #34d399;')
        ->toContain('--warning: #fbbf24;')
        ->toContain('--color-success: var(--success);')
        ->toContain('--color-warning: var(--warning);');
});

test('washed-out desaturated default tokens are not present', function () use ($themeCss) {
    expect($themeCss)->not->toContain('oklch(0.556 0 0)')
        ->not->toContain('oklch(0.205 0 0)');
});
