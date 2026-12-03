# Athrift Implementation Program

This directory is the operating manual for completing the Athrift cooperative platform.
It is written for **AI coding assistants** (and humans) picking up the work mid-stream.

The review that produced these documents found 18 P0 defects across security, accounting
integrity, runtime breakage, and marketplace completeness. Everything here exists so that
any assistant can execute a task without re-deriving context.

## Document map

| File | Purpose |
| --- | --- |
| [00-ROADMAP.md](00-ROADMAP.md) | Phased plan, task IDs, dependency graph, sequencing rules |
| [01-AI-CONTEXT.md](01-AI-CONTEXT.md) | Repo map, guard model, finance invariants, landmines, commands, conventions |
| [02-P0-SECURITY.md](02-P0-SECURITY.md) | SEC-01..SEC-10: authz, impersonation, uploads, KYC storage |
| [03-ACCOUNTING-CORE.md](03-ACCOUNTING-CORE.md) | ACC-01..ACC-12: ledger service, periods, mappings, event catalogue, reports |
| [04-MARKETPLACE.md](04-MARKETPLACE.md) | MKT-01..MKT-10: orders, payments, storefront, fulfilment, returns |
| [05-PWA.md](05-PWA.md) | PWA-01..PWA-05: shipped architecture, caching policy, future work |
| [06-QA-RELEASE.md](06-QA-RELEASE.md) | OPS-01..OPS-08: tests, CI gates, production checklist |
| [08-COMPLETION-GAPS.md](08-COMPLETION-GAPS.md) | GAP-01..GAP-05: post-program gaps — upload dedupe, loan issuance, deposit confirmation, payments, push |
| [11-PROCUREMENT.md](11-PROCUREMENT.md) | PROC-01..PROC-11: suppliers, purchase orders, GRNs, supplier payables, accounting, RBAC, and release plan |
| [TASK_LOG.md](TASK_LOG.md) | **Append-only** status log. Update after every task. |

## Execution protocol

Follow this for every task, in this order:

1. **Read before writing.** Read `01-AI-CONTEXT.md`, then the task's document section,
   then every file the task names. Do not trust line numbers alone — grep for the symbol.
2. **Check dependencies.** The task is only startable when every `Blocked by` task in
   [00-ROADMAP.md](00-ROADMAP.md) is marked `completed` in [TASK_LOG.md](TASK_LOG.md).
3. **Write the test first or with the change.** No task is complete without a Pest test
   that fails before the fix. Never `withoutMiddleware()` or `Gate::after(fn () => true)`
   in a new test — that is how the existing suite hid the authz holes.
4. **Verify, then log.** Run the exact verification commands listed on the task.
   Append an entry to [TASK_LOG.md](TASK_LOG.md) with status, files touched, tests run,
   and anything the next assistant must know.
5. **Do not expand scope.** Fix what the task names. If you find an adjacent bug, add a
   new task row to the roadmap instead of fixing it silently.

## Definition of done

A task is `completed` only when **all** of the following are true:

- [ ] Acceptance criteria in its document section are met, not approximated.
- [ ] A new or updated Pest test covers the behaviour and passes.
- [ ] `vendor/bin/pint --dirty --format agent` is clean.
- [ ] `php artisan test --compact --filter=<Area>` passes.
- [ ] For frontend-touching tasks: `npm run types:check` introduces **no new** errors
      (46 pre-existing errors are catalogued in `06-QA-RELEASE.md`), and the flow was
      exercised in a browser.
- [ ] `TASK_LOG.md` has a new entry. Existing entries are never edited.

## Non-negotiables

These come from `AGENTS.md` and from the review. Violating them is a failed task:

- **No new dependencies** without explicit approval from the user.
- **No money created or destroyed.** Every movement touches the ledger, balanced.
- **No `float` for money.** Use `decimal` casts / integer kobo / the existing
  `Athrift\Shared\Domain\Money` value object.
- **Never cache authenticated HTML** in the service worker.
- **Every admin route carries a `can:` or `permission:` middleware.**
- **`auth:admin` is the only guard for `/admin/*`.** Never mix `auth` and `auth:admin`.

## Quick start for a fresh assistant

```bash
# PHP lives in Herd on this machine
/c/Users/hp/.config/herd/bin/php85.bat artisan test --compact
npm run dev            # or npm run build
```

Start with **SEC-01** in [02-P0-SECURITY.md](02-P0-SECURITY.md). Do not begin accounting
work before `02-P0-SECURITY.md`'s SEC-01..SEC-05 are complete — the ledger is only as
trustworthy as the routes that reach it.
