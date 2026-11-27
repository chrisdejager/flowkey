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

1. **Product** — the problem in the end user's words, a success metric (one real number and how it is measured), the announcement post, one plain-HTML mockup per screen, iterated until the user says "yes, that". If the project has a visual design doc (`docs/design.md`), the mockups follow it. A UI element it doesn't cover yet is designed with rendered options the user picks from, and added to that doc in the same gate. No tech talk: databases, schemas, endpoints, architecture and file names move to Gate 2.
2. **Architecture** — read the existing code first; never design against an imagined codebase. Fit, endpoints, data (with outlines of the queries), main flow, external dependencies (env var names only). **Design for the current phase, except one-way doors.** What this phase builds gets designed; later roadmap items get no design, abstraction or extension point of their own. A choice that is expensive or impossible to undo later — the data model and identities, data that cannot be fetched again, external contracts — is decided now against the roadmap, in its cheapest form that keeps the road open, and listed under *One-way doors*; everything else is a two-way door and stays light. Why: ideas change once things get concrete, and agents tend to build the whole end goal they read in a spec (YAGNI, last responsible moment); but a wrong data model or data never stored can't be refactored away (user, 2026-11-23). This only holds while change stays cheap: the tests and gates of code-quality run from slice 1.
3. **Program design** — files, types and signatures without bodies (readable in seconds: "right" or "wrong"), main flows, test plan, and the least confident decisions, numbered.
4. **Slices** — one line per slice. Slice 1 is a tracer bullet end to end, slice 2 the real happy path, then one capability per slice. Never horizontal.

## Branches

One branch per pull request, named after the plan folder and what it builds: `<plan>/<NN>-<slice-name>` for a slice (`phase-1-tree/07-subitems`), `<plan>/<NN>-<MM>` for an autopilot run over several slices, `<plan>` for a plan without slices (`dev-image-ci`), `harness/<topic>` for work on the way of working itself: skills, `AGENTS.md`, agent hooks (`harness/token-budget`). `deps/<topic>` for a package update outside a plan, such as a security fix (`deps/twig-3.31`). Start it from the latest `main`; after its PR is merged, the next piece of work gets a new branch. Pull requests are merged with a **merge commit**, not squashed. Why: the branch name lands in the merge message and the small step commits stay in `main`, so `git log --first-parent main` reads as one line per slice while `blame` and `bisect` still reach the step that changed a line (user, 2026-11-19). In a Claude cloud session this naming overrides the session's own `ccr-…`/`claude/…` branch: pushing there works, deleting a remote branch does not (the session's git proxy hangs up).

## Building the slices: two modes

The mode is recorded in `00-status.md` (`Mode: guided` or `Mode: autopilot`). The user picks it at Gate 4 and may switch at any slice boundary.

**In both modes: one slice, one fresh context.** The main agent only orchestrates: read `00-status.md`, hand the next open slice (or, in guided mode, its next step) to a new `slice-builder` subagent with a brief that names the plan-doc sections it needs (see *Token budget*), check its result (`make quality` green, the slice's tests honest, the plan docs still match the code), commit, check it off. The main agent never builds a slice itself, so its own context stays small. `00-status.md`, `slices/` and git history are the only memory between slices. Why: across several slices the main context grows only by the briefs and reports, not by every file read and test run (user, 2026-11-26).
- **Run the slice-builder in the background**, so the user can keep talking to the orchestrator while it works: ask about the plan, the diff so far or anything else, and re-steer. The orchestrator answers what it can from the plan docs and the diff; a re-steer, or a question about why the slice-builder chose something, goes to the running slice-builder (SendMessage), not to a new one.
- **The slice-builder's own words reach the user unchanged.** When the user asks why something was done, or the slice-builder reports a choice or a question, pass its answer on verbatim (quoted), not as a summary: the orchestrator did not make the choice.
- **One slice-builder per slice.** The next step, a re-steer and the review fixes for that slice go to the same agent, which keeps its context; the next slice gets a new one.

**Guided** (default) — one slice, or a step of it, at a time, small enough to review. After each: prove it works, check that the plan docs still match the code, check it off, ask "continue or re-steer?". The slice-builder builds only the step its brief names and then reports; it waits for the next step or the re-steer.

**Autopilot** — only when Gates 1–3 are approved and Gate 3 has a test plan.
- Work on the branch named in *Branches* above. Build all slices without waiting for the user, except where *Stop and ask* says so.
- **Check the tools before you start.** Every tool the planned proofs need must work now (the browser extension: call `tabs_context_mcp`; the stack: `make up`). If one is missing, ask while the user is still there — not at the end.
- **One slice, one fresh context**, as above; the slice-builder builds the whole slice before it reports.
- Per slice: the code-quality loop (test first → pass → refactor → `make quality` green), then one commit (why / what / how proven), then check it off in `00-status.md` and write the log in `slices/NN-<name>.md`.
- **Pushing.** In a cloud session (`CLAUDE_CODE_REMOTE=true`) push the branch after each slice commit, so the work leaves the VM. Locally, never push. When all slices are done and reviewed, open a pull request into `main` without asking (the user's standing permission, 2026-11-16); the PR body is the final report. Never merge, never push another branch, never delete anything outside the change.
- **Stop and ask** — blocking, work halts: a quality gate stays red after three honest attempts (attack the premise first), an approved decision turns out wrong, a new dependency is needed, or a slice grows far beyond its plan.
- **Assume and continue** — reversible, work goes on: when the spec is ambiguous on a detail, choose the industry standard, write it under *Assumptions* in `00-status.md` (what, why, what it would cost to change), and continue — first with slices that don't depend on it. Collect these; ask them as one numbered message only when no unblocked slice is left, or at the end.
- **Independent review** before the final report: a fresh `reviewer` subagent that wrote none of the code reads the whole diff against Gates 1–3 and `AGENTS.md`, and lists findings — including every place where the code and the plan docs or diagrams no longer agree. Fix what is clearly right; put the rest in the report.
- **At the end** report: the log, the assumptions made, deviations from Gate 3, quality results, review findings, and a reading order for the diff (domain → application → UI → tests).

## Token budget

Every model call re-reads the whole context, and every new agent starts with ~70k tokens of fixed context (tool definitions, skill list) before it reads anything. Slice 7 measured: 188 calls, the context grew to 234k; command output was only 2% of it, reading docs and code ~17%, the number of calls drove the cost (2026-11-20). So:

- **Command output: only what you need.** Tests and gates: the failures, warnings and the summary line with the counts (`make test 2>&1 | tail -n 30`, or grep for `FAIL|Error|Warning|Tests:|MSI|score`). Once per slice, read the full summary to check that the tests you meant to run did run (compare the counts with the previous run). A long error: save the full output to a file and read only the relevant part; never let a stack trace or a page of HTML flood the context.
- **Read targeted.** `grep -n` the headings or terms first, then read only those line ranges; never `cat` a whole plan doc. A brief for a subagent names the sections and files it needs.
- **Fewer calls.** Batch independent reads and commands in one call. Don't re-read a file you just wrote. In the red-green loop run the narrowest test (one file or filter); run `make test` and `make quality` once per step, not after every edit. Changing files with a script through the shell is fine when it saves calls: measured on a session of 200 turns, it saved ~7% of the tokens, which counts (user, 2026-11-27).
- **Roles, not models.** This skill names agent roles (`slice-builder`, `reviewer`). Each role is defined once, for any agent runtime, in `.agents/agents/<role>.md`; its frontmatter `tools:` and `model:` are read by Claude Code (`.claude/agents` is a symlink to `.agents/agents`) and ignored by runtimes that set them their own way. So the workflow does not change when the model or the runtime does.
- **Fewer fresh agents.** One subagent per slice; send review fixes back to that same agent instead of starting a new one. The independent reviewer gets the diff and the named doc sections, not the whole plan folder.

## Durable context

Offer an ADR (`docs/adr/NNNN-<slug>.md`: context, decision, consequences) for decisions that outlive the feature; never rewrite an old ADR, supersede it with a new one. Record what lives outside the repo (env var names, accounts, dashboards) in `docs/external/`.
