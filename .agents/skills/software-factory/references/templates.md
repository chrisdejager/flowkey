# Templates

One template per file in `docs/plans/<feature>/`. Keep the headings, so every plan reads the same; leave a
section out only with a reason ("no UI", "none"). Sections marked *(if relevant)* are optional.

## `00-status.md` — read at every session start, so keep it short (≤ ~60 lines)

```markdown
# Status: <feature>

- Gate 1 — Product: pending | in progress | APPROVED <date>
- Gate 2 — Architecture: pending | in progress | APPROVED <date>
- Gate 3 — Program Design: pending | in progress | APPROVED <date>
- Gate 4 — Slice plan: pending | in progress | APPROVED <date>

Mode: guided | autopilot (<since when, scope, branch>)

## Resume here
<one or two lines: the next step, and anything to ask the user first>

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [ ] 1. <name> — `slices/01-<name>.md`
- [ ] 2. <name>

## Assumptions and open questions
- <what, why, what it would cost to change> — or "None open."

## Notes for a fresh session
- <what was decided in chat that a new session must know: way of working, preferences, constraints>
```

## `slices/NN-<name>.md` — the log of one slice

```markdown
# Slice N — <name>

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] Na. <step> — done <date>: <what was built>. Decisions: <...>. Proven: <command and result, honesty check>.
- [ ] Nb. <step>

Decisions for slice N:
1. <decision> — <why; alternative rejected>
```

## `01-product.md` — Gate 1, no tech talk

```markdown
# Product: <feature>

## Problem
<the problem in the end user's words, not the developer's>

## Success metric
<one real number (conversion, time, taps, tickets, …) and how it is measured>

## Announcement — the blog post before the feature
<3–6 sentences announcing it to users. If you can't write this, you're building the wrong thing.>

## Scope
**In:** <…>
**Out (later):** <…>

## Behaviour rules *(if relevant)*
- <rules the user states in their own words: "a new item goes to the bottom">

## Screens
- `mockups/<screen>.html` — <what it shows> — or "no UI"
```

Banned here: databases, schemas, endpoints, architecture, file names — move them to Gate 2. Mockups are plain
HTML, one file per screen, no framework or build step, iterated until the user says "yes, that".

## `02-architecture.md` — Gate 2, after reading the existing code

```markdown
# Architecture: <feature>

## Fit
<which existing modules or services it touches, and how; a C4 context/container diagram in Mermaid>

## Domain map *(if the project uses DDD)*
<contexts: core / supporting / generic, which way the dependencies point; a context map in Mermaid>

## Endpoints
<verb + route + purpose, one line each — or "none">

## Data
<new or changed tables, with outlines of the queries that hit them; an ER diagram in Mermaid>

## Flow
<the end-to-end call order of the main path; a sequence diagram in Mermaid>

## Debugging & observability *(if relevant)*
<request ids, logs, how a production problem is reproduced locally>

## External
<third-party APIs, webhooks, env var NAMES (never values) — or "none">

## One-way doors
<choices that are expensive or impossible to undo later (data model, identities, data that cannot be fetched again,
external contracts): per choice the roadmap need it protects and the cheapest form chosen now — or "none">

## Decisions
1. <decision> — <why; alternative>
```

## `03-program-design.md` — Gate 3, the step everyone skips

```markdown
# Program Design: <feature>

## Files
<every file created or changed, one line each on why it lives there; a component diagram in Mermaid>

## Types & signatures
<code blocks with types and signatures, NO bodies — readable in seconds: "right" or "wrong">

## Call stack
<per main flow, what calls what, top to bottom; sequence diagrams in Mermaid>

## Test plan
<per test file: the test names and what each asserts, before any of them exist>

## Least confident decisions
1. <the calls most worth challenging now, while changing them is free>
```

## `04-slices.md` — Gate 4

```markdown
# Slices: <feature>

Build order. Every slice ends in a working, testable state and a feedback moment.

1. **Tracer bullet** — <hardcoded/mocked, wired end to end: it does almost nothing, but it runs>. Proof: <…>
2. **<real happy path>** — <…>. Proof: <…>
3. **<one capability: a rule, an error case, an edge case, polish>** — <…>. Proof: <…>
```

Never horizontal (all database, then all services, then all UI, nothing testable until the end).
