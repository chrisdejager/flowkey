# Slice 5b — Visual design from the mockups

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- Tokens, base styles and shared classes (card, button, icon button, chip, form controls) in `web/src/styles.css`;
  `docs/design.md` describes them. Plain CSS, no dependency.
- Label colours: `labelChipClass(sortOrder)` (`labels/label-colour.ts`, unit test) cycles the five chip pairs of the
  mockups. Track rows only carry label names, so `LabelPalette` (root service, one `GET /api/labels` when the set page
  opens, silent on failure) maps a name to its sort order; unknown labels get a neutral chip. The labels screen uses
  the list index directly.
- Restyled: header, picker, set page (source playlist rows, dashed insert slots, selected and candidate markers,
  selected-track card, mode tab, suggestions table), labels screen. Two columns wrap to one; wide lists scroll inside
  their card, the page never scrolls sideways (375px: scrollWidth 375).
- Behaviour unchanged. Test edits only where markup moved: brand/button selectors in `app.spec.ts`, the set page spec
  expects the new `GET /api/labels` and checks chip colours.
- Differs from the mockups: the header has brand and Labels only (playlist name sits above the source card; index
  status and Refresh come with slice 9); no play buttons, filters, sort or found/released filter chips (slices 6, 8);
  a small "All playlists" back link remains under the header. The browser pane renders at most ~800px wide, so
  1440px was verified by metrics (no horizontal overflow), 800 and 375 by screenshots.

Results (`make fe-quality INFECTION_BASE=fd35ea2`): web 95 tests; build and lint clean; Stryker 100%; Mermaid parses.
