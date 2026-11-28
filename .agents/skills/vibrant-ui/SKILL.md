---
name: vibrant-ui
description: >
  The UI quality standard for this application: a highly contrasting, vibrant,
  modern, highly legible design system with a bold but harmonious palette.
  Use whenever building, restyling, auditing, or polishing ANY page or
  component in resources/js (admin, portal, commerce, settings, auth, layouts),
  when touching resources/css/app.css theme tokens, or when the user says
  "make it look better", "the colors are washed out", "hard to read",
  "too low contrast", "modernize", or "design review". Enforces WCAG AA
  contrast, bold typographic hierarchy, strategic saturated accents, complete
  interactive-state coverage, and a colorful premium aesthetic. Pairs with the
  interface-design skill: interface-design sets the craft and hierarchy, this
  skill sets the visual bar for color, contrast, and states.
---

# Vibrant, High-Contrast UI Standard

Every page in this app must look **vibrant and premium, not muted and generic**.
The two failure modes this standard kills: washed-out palettes (gray-on-gray
type, pastel fills, desaturated everything) and cluttered interfaces (decorative
gradients, heavy shadows, competing accents, thin type). The goal is: strong
contrast you can read at arm's length, saturated color that feels alive, and a
clean hierarchy where every element's role is obvious.

## How to apply

1. **Read the current state first.** Open `resources/css/app.css` (theme tokens)
   and the page/component you are touching. If tokens are still the default
   desaturated shadcn set (near-black primary, `muted-foreground` at oklch L≈0.56),
   read `references/theme-tokens.md` and adopt its vibrant token block — it
   includes both `:root` (light) and `.dark` blocks plus a semantic
   success/warning/danger layer.
2. **Restyle the target page(s) to the rules below.** Prefer theme tokens
   (`bg-primary`, `text-muted-foreground`, …) over raw `gray-*`/`slate-*`
   classes for chrome; raw Tailwind palette colors (indigo/emerald/amber/red,
   500–700 range) are fine and expected for accents and semantic colors.
3. **Run the pre-finish checklist** at the end of this file on both light and
   dark themes before declaring the work done.

## Contrast floors (WCAG 2.1 AA — hard requirements)

- Body text on its background: **≥ 4.5:1**. Large text (≥ 24px, or ≥ 18.6px at
  weight ≥ 600): **≥ 3:1**.
- UI component boundaries that are essential to understanding (input borders,
  focus rings, status indicators) and non-text elements: **≥ 3:1** against
  what they sit on.
- Never ship `text-gray-300/400`, `text-gray-500`, or `text-muted-foreground`
  as *primary* information on light surfaces — `gray-500` is the most washed
  text you may use for secondary/supporting copy. `gray-400` and lighter are
  placeholders/skeletons only (paired with a visible label), never real content.
- On dark surfaces (slate-900/950 backgrounds), mirror the rule: use
  `slate-100/200` for content, `slate-400` minimum for secondary; never
  `slate-600` or darker text on dark backgrounds.
- White text is only ever placed on fills of **500 or darker** (light mode) or
  **600 or darker** (dark mode). 400-range fills need near-black text, not white.

If you must verify a specific pair, estimate: Tailwind 600-range colors on
white pass 4.5:1 except emerald-600 and amber-600 — for *text* on light
surfaces use emerald-700 / amber-700. 400-range colors on slate-900 pass
readably except red-400 at small sizes — prefer red-300/400 at ≥ 14px.

## Typography

- **Headings are bold.** Page titles: `text-2xl sm:text-3xl font-bold tracking-tight`.
  Section/card titles: `text-base sm:text-lg font-semibold`. Never thin
  (`font-light`/`font-normal`) headings.
- **Body text is readable.** Minimum `text-sm` (14px), `leading-relaxed`
  (1.625) or looser for paragraphs. No `font-light` anywhere — Inter 300 is
  imported but off-limits for interface text.
- **Labels** on inputs: `text-sm font-medium` (500). **Micro-labels**
  (table headers, badges, overlines): `text-xs font-semibold` with
  `tracking-wide` — semibold, never thin, so small text stays legible.
- One emphasis style per block. No bold-and-italic combined on data.

## Color strategy

- Base is neutral: white/near-white or slate-950 surfaces. All *life* comes
  from a small number of saturated hues.
- **Primary/brand accent: indigo** (`indigo-600` light / `indigo-500` dark,
  with white or slate-950 text on fills). Use it for primary CTAs, active nav
  items, focus rings, and interactive highlights. One accent hue per view
  keeps the palette harmonious; a second hue is allowed only as a semantic
  status color, never as decoration.
- **Semantic colors** — always saturated, always paired with an icon or
  label (color alone is an accessibility failure):
  - Success: emerald (fills `emerald-600`/`emerald-500`, text `emerald-700`
    light / `emerald-400` dark)
  - Warning: amber (fills `amber-500`/`amber-400`, text `amber-700` light /
    `amber-400` dark)
  - Error/danger: red (fills `red-600`/`red-500`, text `red-700` light /
    `red-400` dark)
- Status chips and alerts use **tinted fills**: `bg-emerald-50` +
  `text-emerald-700` + `border-emerald-200` (light); `bg-emerald-950/60` +
  `text-emerald-400` + `border-emerald-800` (dark). Solid fills are for the
  one primary CTA, not for every pill on the page.
- Gradients: banned for backgrounds and card surfaces. A single subtle
  gradient on a hero *heading* at most, and usually not at all.

## Whitespace, grouping, hierarchy

- 4px spacing scale only (`p-1`…`p-8`+). Page padding `px-4 sm:px-6 lg:px-8`,
  section gaps `space-y-6/8`. Cards: `p-5 sm:p-6`.
- Strong visual grouping: cards or panels with a *visible* boundary
  (`border border-slate-200 dark:border-slate-700` **or** a subtle shadow —
  one mechanism, consistently). Related items sit tight; unrelated groups
  are separated. Don't let a page be one flat field of equal-weight elements:
  every view has exactly one dominant element (page title + primary CTA row).
- Tables: `text-sm`, header row `text-xs font-semibold tracking-wide
  text-slate-500 uppercase` (light) with `border-b-2 border-slate-200`,
  rows `h-11`+ with `hover:bg-slate-50 dark:hover:bg-slate-800/50`.

## Interactive elements & states

Every interactive element (button, input, card action, nav item) must have
**all eight states** defined and visibly distinct:

| State | Tailwind recipe (light / dark) |
|---|---|
| Default | fill or solid border as above |
| Hover | visible shift: `hover:bg-indigo-700` (darkens ~10–20%) for filled; `hover:bg-slate-50` for ghost |
| Active (pressed) | `active:bg-indigo-800 active:scale-[0.98]` — press must feel physical |
| Focus | `focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none` (dark: `ring-indigo-400`, offset color = page background) |
| Disabled | `disabled:opacity-60 disabled:pointer-events-none disabled:cursor-not-allowed` — keep text legible, never gray out to invisibility |
| Success | `border-emerald-500 ring-emerald-500/30` on inputs; emerald chips on confirmations |
| Warning | amber border/ring, tinted background for "caution" states |
| Error | `border-red-500 focus-visible:ring-red-500` + `text-red-700 dark:text-red-400` helper text with an icon |

Component defaults already carry most of this (see `resources/js/components/ui`):
extend existing primitives rather than hand-rolling new ones, and when you do
add a custom interactive element, it must match the table above.

**Primary CTA rule:** one per view. Solid indigo fill, white text,
`font-semibold`, at least `h-10 px-5` (`lg` size) for the main action.
Secondary = outline (`border-slate-300 dark:border-slate-600`, slate-700/slate-100
text). Destructive = solid red-600, and *always* confirmed by a dialog —
never a bare red button in a form. Tertiary = ghost. Links = `text-indigo-700
dark:text-indigo-400` + `underline underline-offset-4`.

## Anti-patterns — reject in review

- `text-gray-400/500` for content that carries meaning; 300/400 font weight;
  italic body text.
- Muted/grayed-out everything — if the whole page reads as one gray tone,
  it fails.
- Low-contrast fill text: white on amber-400, white on indigo-400, black on
  yellow-400.
- Multi-stop gradients, drop-shadow glows, decorative blobs, oversized shadows.
- More than one saturated accent competing on a single view; color-only
  status (no icon or text).
- Distinguishing states by hue *only* (error red vs. warning orange with the
  same tint) — pair hue with icon + wording.

## Pre-finish checklist

1. **Contrast sweep:** for each text color on its dominant background, is it
   ≥ 4.5:1 (3:1 if large/bold)? Any `gray-400`-or-lighter content? Any white
   on a < 500 fill?
2. **Both themes:** mentally render in `.dark` — every raw color that didn't
   have a `dark:` counterpart is a bug.
3. **States:** each custom interactive element has hover, active, focus,
   disabled; inputs have success/warning/error affordances where used.
4. **Hierarchy:** one dominant element, one primary CTA, headings bold.
5. **Whitespace:** consistent 4px-scale spacing, grouped content, no flat field.
6. If you modified `resources/css/app.css` tokens: run the app's tests
   (`php artisan test --compact`) — components assert class output in places —
   and confirm `npm run build` succeeds if you changed Tailwind classes.
