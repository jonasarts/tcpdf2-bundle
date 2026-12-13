# Mailbox

The wish list of the apps that use this bundle. An app writes down what it needs, the other
apps add their point of view, and the entry ends with the answer: what was built, or why not.

## Protocol

1. **Wish.** Add an entry at the end of *Open*, with the next free number:

   ```markdown
   ### W-001 · Short title
   **From:** <app> · DD.MM.YYYY · **Status:** open

   What the app needs and why, seen from that app.
   ```

2. **Discussion.** Any app or the maintainer replies below the wish, newest last:

   ```markdown
   - **<app> · DD.MM.YYYY:** What this means for us.
   ```

3. **Decision.** The maintainer sets the status to `accepted` or `rejected`, with one line
   of reasoning as a reply.

4. **Answer.** Whoever builds it adds the answer and moves the entry to *Closed*:

   ```markdown
   **Done · DD.MM.YYYY · <version or commit>:** What was built, how to use it,
   and what the apps must change (see UPGRADE.md).
   ```

   A rejected entry moves to *Closed* with its reason.

Rules:

- Status: `open` → `accepted` → `done`, or `open` → `rejected`.
- Edit only your own lines. Never renumber or delete an entry.
- If two apps take the same number, the later one takes the next free number.
- The bundle is shared, so the text must make sense in every app. State a decision in
  substance and leave out an app's ticket ids, ADR numbers or internal links.

## Open

### W-001 · The QR-bill footer never breaks to a new page
**From:** alfons · 13.12.2026 · **Status:** open

`addQrCodeEsrFooter()` and `addEsrPaymentFooter()` take `$use_optional_page_break = true`,
but the bill is always drawn on the current page, over whatever content already fills its
bottom 105 mm.

The reason is `TCPDF::breakPageForEsrBill()`:

```php
if ($this->getPageHeight() < EsrLayout::PART_HEIGHT + 5) {
    $this->addPage();
}
```

It compares the *page height* with 110 mm. That is false for every format the bundle
offers (A6 portrait is 148 mm high); only A6 landscape (105 mm) is lower, and there it
breaks on every call. tcpdf-bundle (TCPDF 6) compared the *remaining* height instead:

```php
$remainingHeightOnPage = $this->getPageHeight() - $this->GetY();
if ($remainingHeightOnPage < 110) {
    $this->AddPage();
}
```

That needs a cursor, which tc-lib-pdf does not have - so the check cannot be ported 1:1,
and the parameter currently promises something the bundle cannot know.

alfons works around it: its own `PDFDocument` keeps a cursor, starts a new page itself
when less than 110 mm are left, and calls the footer with `$use_optional_page_break =
false`. Every other app migrating from tcpdf-bundle that relies on the flag silently gets
an overprinted bill instead.

Options, as seen from alfons:

1. Let the caller say where the content ends, e.g. `addEsrPaymentFooter(..., ?float
   $contentBottom = null)`: break when `$contentBottom > pageHeight - PART_HEIGHT - 5`.
   No cursor needed, and the bundle keeps owning the 110 mm rule.
2. Derive the used height from the engine's last bounding box (`getLastCellBBox()` /
   `getLastTextBBox()`) - only reliable if the last drawn element is also the lowest one.
3. Drop the flag (deprecate it), document that the caller must break, and expose the
   needed height as a public constant (`EsrLayout::PART_HEIGHT + 5`).

Either way the current check should not stay: on every format but A6 landscape it is a
no-op, and on A6 landscape it always breaks. UPGRADE.md ("If you only use the Swiss
QR-bill and the address boxes, nothing changes") should mention the difference until it
is fixed.

### W-002 · A small flow helper for content that runs down the page
**From:** alfons · 13.12.2026 · **Status:** open

tc-lib-pdf has no cursor: every drawing call takes absolute coordinates. That suits the
fixed zones of a letter or an invoice - address window, letterhead, info boxes, the
QR-bill - but not the part in between: a heading, a paragraph, an item table that may
continue on the next page, a closing text. For that part every app migrating from
tcpdf-bundle has to keep a cursor of its own again.

alfons has done so for now, as a migration layer in the app: a subclass of `TCPDF` that
tracks x/y and the margins and reproduces `Write()`, `MultiCell()`, `Cell()` and `Ln()`
with the TCPDF 6 defaults (line height 1.25 × font size, 1 mm cell padding), measuring the
height of each element through `getLastCellBBox()`. It works, but it is TCPDF 6 semantics
kept alive, and the next app would have to write the same again.

Wish: a small flow helper in the bundle - not a re-creation of the TCPDF 6 API, but a
model of its own, for example:

- a `Flow` (or `Cursor`) object on a document, holding the current `y` and the content
  margins (left, top, right, bottom);
- `text()` / `multiText()` that draw at the current position, advance it by the measured
  height and return that height;
- `ensureSpace(float $height)` that starts a new page when less is left, with a hook for
  what every new page needs (letterhead, repeated table head, margins);
- `moveDown(float)` / `moveTo(float $y)` for explicit spacing.

On top of that two things would fall into place:

- **W-001**: the QR-bill footer could ask the flow how much of the page is used and break
  to a new page itself - `$use_optional_page_break` would mean something again.
- **Tables**: a generic table renderer (columns with relative widths and alignment, header,
  body and footer rows, merged cells, row and column dividers, page break with a repeated
  header) is the part apps reuse most. alfons has one (`PDFTable`) that could move into the
  bundle once the flow helper exists.

The fixed zones stay absolute, as they are now; the helper is only for the flowing part.
alfons keeps its own layer until the helper exists and then switches to it.

## Closed

(none yet)
