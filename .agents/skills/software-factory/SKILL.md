---
name: software-factory
description: Chris's 4-gate feature workflow (after Dex Horthy) — Product, Architecture, Program Design, Vertical Slices — with his explicit approval at every gate before implementation code exists, then the slices built in guided or autopilot mode. Use when starting a new feature, a new project, or any change across several files. Not for trivial tweaks like renames, copy changes or one-line config edits.
---

# Software Factory

Make the important decisions before code exists, where changing them costs a sentence. Four gates, in order; each needs explicit approval ("approve", "yes", "continue" — anything else means revise and ask again). No implementation code before the slice plan is approved.

Run them for a real feature: several files, a new endpoint, table or screen, or a diff of roughly 100+ lines. Skip them for trivial tweaks, throwaway code, or when the user says so. If in doubt, ask once.

## Files

`docs/plans/<feature>/`: `00-status.md` (gate approvals, mode, slice checklist, assumptions and open questions, notes for a fresh session), `01-product.md` + `mockups/`, `02-architecture.md`, `03-program-design.md`, `04-slices.md`, `slices/NN-<name>.md`. Templates for each: [references/templates.md](references/templates.md) — read it before writing a gate doc or a new status file.

- `00-status.md` stays short (≤ ~60 lines) with one "Resume here" line. The log per slice (steps, decisions, how it was proven) goes in `slices/NN-<name>.md`, linked from the checklist. Why: the status is read at every session start; logs only when needed.

- At session start, if `00-status.md` exists: read the folder and continue from the first open gate or slice.
- Nothing decided may live only in chat. At every gate and slice boundary the docs are complete enough for a fresh session.
- **The plan docs follow the code.** A slice that changes a file, type, signature, endpoint or flow described in Gate 2 or 3 updates that doc, text and Mermaid diagram, in the same commit. A small deviation is a doc edit, noted in the slice log; a changed decision reopens the gate. Why: a spec keeps code and docs in sync only until the first slice; after that the code is the truth, and an agent that reads a stale plan builds against an imagined codebase.
- **When a phase is done**, its plan folder is frozen as the record of what was decided. The current state of the system lives in `docs/architecture.md`: the architecture and program-design diagrams brought over from the finished phase and kept up to date from then on. The next phase's Gate 2 starts from it and from the code, not from an old plan.

## Gates

At each gate: write the doc, summarize the decisions in at most ~10 bullets with the path (don't paste the whole doc into chat), and ask **"Approve Gate N, or what should change?"**. On approval, mark it `APPROVED <date>` in `00-status.md`. If a later gate shows that an approved decision is wrong: stop, fix that doc, reopen that gate.

1. **Product** — the problem in the end user's words, a success metric (one real number and how it is measured), the announcement post, one plain-HTML mockup per screen, iterated until the user says "yes, that". No tech talk: databases, schemas, endpoints, architecture and file names move to Gate 2.
2. **Architecture** — read the existing code first; never design against an imagined codebase. Fit, endpoints, data (with outlines of the queries), main flow, external dependencies (env var names only).
3. **Program design** — files, types and signatures without bodies (readable in seconds: "right" or "wrong"), main flows, test plan, and the least confident decisions, numbered.
4. **Slices** — one line per slice. Slice 1 is a tracer bullet end to end, slice 2 the real happy path, then one capability per slice. Never horizontal.

## Building the slices: two modes

The mode is recorded in `00-status.md` (`Mode: guided` or `Mode: autopilot`). The user picks it at Gate 4 and may switch at any slice boundary.

**Guided** (default) — one slice, or a step of it, at a time, small enough to review. After each: prove it works, check that the plan docs still match the code, check it off, ask "continue or re-steer?".

**Autopilot** — only when Gates 1–3 are approved and Gate 3 has a test plan.
- Work on branch `feature/<feature>`. Build all slices without waiting for the user, except where *Stop and ask* says so.
- **Check the tools before you start.** Every tool the planned proofs need must work now (the browser extension: call `tabs_context_mcp`; the stack: `make up`). If one is missing, ask while the user is still there — not at the end.
- **One slice, one fresh context.** The main agent only orchestrates: read `00-status.md`, hand the next open slice to a new subagent with the plan docs as its brief, check its result (`make quality` green, the slice's tests honest, the plan docs still match the code), commit, check it off. The main agent never builds a slice itself, so its own context stays small. `00-status.md`, `slices/` and git history are the only memory between slices.
- Per slice: the code-quality loop (test first → pass → refactor → `make quality` green), then one commit (why / what / how proven), then check it off in `00-status.md` and write the log in `slices/NN-<name>.md`.
- **Pushing.** In a cloud session (`CLAUDE_CODE_REMOTE=true`) push `feature/<feature>` after each slice commit, so the work leaves the VM. Locally, never push. Never merge, never push another branch, never delete anything outside the change.
- **Stop and ask** — blocking, work halts: a quality gate stays red after three honest attempts (attack the premise first), an approved decision turns out wrong, a new dependency is needed, or a slice grows far beyond its plan.
- **Assume and continue** — reversible, work goes on: when the spec is ambiguous on a detail, choose the industry standard, write it under *Assumptions* in `00-status.md` (what, why, what it would cost to change), and continue — first with slices that don't depend on it. Collect these; ask them as one numbered message only when no unblocked slice is left, or at the end.
- **Independent review** before the final report: a fresh subagent that wrote none of the code reads the whole diff against Gates 1–3 and `AGENTS.md`, and lists findings — including every place where the code and the plan docs or diagrams no longer agree. Fix what is clearly right; put the rest in the report.
- **At the end** report: the log, the assumptions made, deviations from Gate 3, quality results, review findings, and a reading order for the diff (domain → application → UI → tests).

## Durable context

Offer an ADR (`docs/adr/NNNN-<slug>.md`: context, decision, consequences) for decisions that outlive the feature; never rewrite an old ADR, supersede it with a new one. Record what lives outside the repo (env var names, accounts, dashboards) in `docs/external/`.
