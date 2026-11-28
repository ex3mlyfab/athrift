# Vibrant theme tokens (copy-paste for `resources/css/app.css`)

Replace the `:root` and `.dark` blocks in `resources/css/app.css` with the
values below, and add the semantic success/warning layer (new `@theme`
mappings shown after). Values are standard Tailwind palette hexes (noted in
comments) so the palette stays harmonious and predictable.

```css
:root {
    --background: #ffffff;            /* white */
    --foreground: #0f172a;            /* slate-900 — near-black ink, ~16:1 */

    --card: #ffffff;
    --card-foreground: #0f172a;       /* slate-900 */

    --popover: #ffffff;
    --popover-foreground: #0f172a;    /* slate-900 */

    --primary: #4f46e5;               /* indigo-600 — saturated brand accent */
    --primary-foreground: #ffffff;

    --secondary: #eef2ff;             /* indigo-50 — tinted, not gray */
    --secondary-foreground: #3730a3;  /* indigo-800 */

    --muted: #f1f5f9;                 /* slate-100 */
    --muted-foreground: #475569;      /* slate-600 — ~7.5:1, readable secondary text */

    --accent: #eef2ff;                /* indigo-50 — hover wash */
    --accent-foreground: #3730a3;     /* indigo-800 */

    --destructive: #dc2626;          /* red-600 */
    --destructive-foreground: #ffffff;

    --border: #cbd5e1;                /* slate-300 — visible boundaries */
    --input: #cbd5e1;                /* slate-300 */
    --ring: #4f46e5;                 /* indigo-600 — focus rings match brand */

    --chart-1: #4f46e5;              /* indigo-600 */
    --chart-2: #059669;             /* emerald-600 */
    --chart-3: #d97706;             /* amber-600 */
    --chart-4: #db2777;             /* pink-600 */
    --chart-5: #0284c7;             /* sky-600 */

    --radius: 0.625rem;

    --sidebar: #ffffff;
    --sidebar-foreground: #0f172a;   /* slate-900 */
    --sidebar-primary: #4f46e5;       /* indigo-600 */
    --sidebar-primary-foreground: #ffffff;
    --sidebar-accent: #eef2ff;        /* indigo-50 */
    --sidebar-accent-foreground: #3730a3; /* indigo-800 */
    --sidebar-border: #e2e8f0;        /* slate-200 */
    --sidebar-ring: #4f46e5;          /* indigo-600 */
}

.dark {
    --background: #020617;           /* slate-950 — deep, not muddy gray */
    --foreground: #f1f5f9;           /* slate-100 */

    --card: #0f172a;                 /* slate-900 — card lifts off background */
    --card-foreground: #f1f5f9;      /* slate-100 */

    --popover: #0f172a;              /* slate-900 */
    --popover-foreground: #f1f5f9;   /* slate-100 */

    --primary: #6366f1;              /* indigo-500 — lighter on dark, white text passes */
    --primary-foreground: #ffffff;

    --secondary: #1e1b4b;           /* indigo-950 */
    --secondary-foreground: #c7d2fe; /* indigo-200 */

    --muted: #1e293b;               /* slate-800 */
    --muted-foreground: #94a3b8;     /* slate-400 — ~5:1 on slate-900/950 */

    --accent: #1e1b4b;              /* indigo-950 — hover wash */
    --accent-foreground: #c7d2fe;   /* indigo-200 */

    --destructive: #ef4444;         /* red-500 — brighter on dark */
    --destructive-foreground: #ffffff;

    --border: #334155;              /* slate-700 — visible on dark */
    --input: #334155;               /* slate-700 */
    --ring: #818cf8;                /* indigo-400 */

    --chart-1: #818cf8;            /* indigo-400 */
    --chart-2: #34d399;            /* emerald-400 */
    --chart-3: #fbbf24;            /* amber-400 */
    --chart-4: #f472b6;            /* pink-400 */
    --chart-5: #38bdf8;            /* sky-400 */

    --sidebar: #0f172a;            /* slate-900 — sidebar lifts off slate-950 */
    --sidebar-foreground: #f1f5f9; /* slate-100 */
    --sidebar-primary: #6366f1;     /* indigo-500 */
    --sidebar-primary-foreground: #ffffff;
    --sidebar-accent: #1e1b4b;      /* indigo-950 */
    --sidebar-accent-foreground: #c7d2fe; /* indigo-200 */
    --sidebar-border: #1e293b;       /* slate-800 */
    --sidebar-ring: #818cf8;         /* indigo-400 */
}
```

Add this semantic layer (new `@theme` mappings + CSS vars) so success/warning
have first-class tokens instead of ad-hoc classes:

```css
@theme {
    /* …existing mappings… */
    --color-success: var(--success);
    --color-success-foreground: var(--success-foreground);
    --color-warning: var(--warning);
    --color-warning-foreground: var(--warning-foreground);
}

:root {
    --success: #059669;            /* emerald-600 */
    --success-foreground: #ffffff;
    --warning: #d97706;             /* amber-600 */
    --warning-foreground: #ffffff;
}

.dark {
    --success: #34d399;            /* emerald-400 */
    --success-foreground: #022c22; /* emerald-950 — dark text on light fill */
    --warning: #fbbf24;             /* amber-400 */
    --warning-foreground: #451a03; /* amber-950 */
}
```

Notes:

- Semantic *text* colors for inline status copy: light mode `text-emerald-700`,
  `text-amber-700`, `text-red-700`; dark mode `text-emerald-400`,
  `text-amber-400`, `text-red-400` (the 600/700-range greens/ambers fail
  4.5:1 on white, which is why status text skips them in light mode).
- After changing tokens, run `npm run build` (verify no Vite manifest issues)
  and `php artisan test --compact` (some component assertions snapshot class
  names, not colors — they should survive; investigate if any fail).
