---
name: code-quality
description: Chris's rules for how code is written and verified on every change, after Uncle Bob's ub-mode — test first, illegal states impossible, idempotent operations, honest behaviour tests, a domain glossary, and objective gates (static analysis, CRAP, mutation testing) behind `make quality`. Use for every code change in projects that use software-factory; in autopilot mode these gates replace the user's step-by-step review.
---

# Code Quality

After Uncle Bob's ub-mode. Every change: make it work → make it right → commit.

## Make it work

- **Test first.** See it fail for the reason you expect, then make the smallest change that passes. A test that would still pass if every function returned nothing gets thrown out. If an honest test is impractical, say so instead of writing a bad one. Never comment out, skip or weaken a test to get to green: fix the code, or stop and ask.
- **Data shape before logic.** Make illegal states and values impossible to construct. Parse outside input once at the boundary and trust it inside. Keep business logic pure.
- **One decision in one place.** Smallest edit that solves the problem — but don't bolt a new requirement onto an old design: design it as if it had been there from the start, and deliver that in pieces. Take complexity out before adding any.
- **Idempotent operations.** A retry, or a rerun after a crash halfway, ends in the same state.
- **One writer** per piece of shared mutable state, enforced by the structure.
- **Glossary.** Keep `docs/glossary.md` with the domain terms as used in code and conversation.
- **Build the lever.** For repetitive, non-obvious work, do one unit by hand, then build the script that does the rest the same way.

## Make it right

- **Root causes.** Reproduce the bug in a test, fix the cause. A guard that hides the crash is not a fix.
- **Attack the premise.** When two fixes resting on the same assumption fail, stop. State the assumption in one sentence, find which component holds a responsibility it shouldn't, and move it. Only then try again.
- **Refactor under pinned behaviour**: tests first, then structure, then proof nothing changed.
- **`make quality` is green** before a unit counts as done:
  - static analysis at the strictest level — no ignores, no baseline additions; for TypeScript: a strict build and the typed lint rules;
  - CRAP < 10 per method: split it, test it, or both;
  - no surviving mutants in changed code, backend and frontend: cover them, or delete the code as dead;
  - real duplication removed — but don't merge code that only looks alike;
  - every Mermaid diagram in `docs/` parses (`make docs-check`, Mermaid's own parser; it proves the diagram renders, not that it matches the code — that is the rule above).
- **The gates run locally, not in CI** (user, 2026-12-01: the free Actions minutes ran out, almost all on `quality.yml`). Locally or in a Claude cloud session, run the full `make test` + `make quality` (and `make e2e` where the project has it) once per unit before it counts as done, and again on the final commit before a pull request; in the red-green loop the narrowest test is enough. The pull request body says which gates ran green on which commit. `.github/workflows/quality.yml` stays as a manual run only (Actions → quality → Run workflow), e.g. at the end of a phase with `full=true`, which mutates all code so a weakened test cannot leave untouched code with surviving mutants. When more people work on a project, bring CI back on pull requests: a self-hosted runner, or a public repo (free minutes).

## Commit

- Small, ordered commits. Each message says why, what changed, and how it was proven.
- **Docs travel with the code.** Docs that describe the changed code — plan docs, `docs/architecture.md`, `docs/glossary.md`, `docs/debugging.md`, their Mermaid diagrams — are updated in the same commit. A unit is not done while a doc describes the old code.
- Keep a log of actions and their reasons; report it when done.
- When to commit and push: guided mode — when the user asks; autopilot — on the feature branch; push it only in a cloud session (see software-factory).
