# Interface design system

## Direction

Admin tools should feel like a precise cooperative-finance workbench: calm,
trustworthy, and operational rather than promotional. Keep navigation familiar
to the existing admin shell and let the current task lead the content area.

## Palette and surfaces

- Use the shared semantic Tailwind tokens: `background`, `foreground`, `card`,
  `muted`, `muted-foreground`, `border`, `primary`, `accent`, `destructive`,
  and `ring`. Do not introduce page-specific hex colors.
- The admin shell's established identity is deep navy with emerald active
  accents. Use the shared primary token for those accents and statuses; use
  semantic colors only when they convey meaning.
- Prefer quiet surface changes and fine tokenized borders. Cards use
  `bg-card`, `border-border`, and restrained `shadow-sm`; explanatory blocks
  use a muted surface. Avoid mixing in decorative gradients or heavy shadows.
- Preserve dark-mode support through semantic tokens. Explicit semantic status
  treatments should include corresponding dark variants.

## Hierarchy and typography

- Give each view one focal task. On migration pages, the selected import title
  and the upload action lead; templates and guidance support them.
- Use foreground color and weight before increasing font size. Page titles use
  `text-2xl` / `sm:text-3xl`, bold weight, tight tracking, and balanced wrapping.
- Use `text-lg` semibold for card titles; `text-sm` with relaxed leading for
  descriptions and instructions; reserve small uppercase tracked text for
  compact section labels.
- Keep supporting and metadata text muted, while essential instructions remain
  foreground-colored and readable.

## Layout and spacing

- Use a 4px spacing base with Tailwind spacing utilities.
- Admin content is fluid within a centered `max-w-6xl` container. Use a
  generous `space-y-8` between major sections and tighter gaps inside cards.
- Use responsive grids for overview choices and a narrower `max-w-3xl` for
  focused data-entry tasks.
- Keep controls and links comfortably tappable (`min-h-10` or larger) and make
  layouts wrap naturally on narrow screens.

## Reusable admin patterns

- **Admin section header:** small contextual eyebrow with icon, clear page
  title, concise supporting sentence, and a secondary back action on subpages.
- **Overview choice card:** semantic card surface, compact primary-tinted icon
  tile, clear title and description, one prominent primary action, and a
  secondary template/download link.
- **Import card:** icon and title first; explain requirements in a muted
  inset panel; place template download before file selection; show file name,
  inline validation errors, upload progress, success feedback, and a disabled
  submit state while processing.
- Use native links and form controls plus the existing shared `Button`, `Card`,
  `Input`, `Label`, and `InputError` components. Keep generated route helpers
  for navigation and form destinations.
- Interactive elements need visible focus, hover, active, and disabled states.
  Associate labels and inline errors with their controls; announce completion
  feedback with a status role.
