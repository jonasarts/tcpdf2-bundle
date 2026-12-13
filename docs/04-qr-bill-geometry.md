QR-bill geometry
================

Every coordinate the QR-bill renderer places, in one table, so a position can be argued
about before it is changed. All values are millimetres.

**Origin.** `x` runs from the left edge of the page, `y` from the **fold line** — the top
edge of the bill, 105 mm above the bottom edge of the page: 192 mm down an A4 page
(297 − 105), where a `y` of 12 therefore means 204 mm from the top of the page. The renderer works in page coordinates; this table uses the fold
line because that is what the Style Guide's drawings are dimensioned against.

**Placement.** The bill sits at the bottom edge of the current page, left-aligned, on any
page that holds its 210 × 105 mm: A4 portrait, A3 in both orientations, A4 landscape and
A5 landscape. On a wider page the area to the right of 210 mm stays free. A page narrower
than 210 mm (A5 portrait, A6) cuts the bill off; drawing it there raises a deprecation and
throws in 9.0.

**Sources.**

- **Grid** — the dimensioned drawing "Präzise Masse" (Style Guide page 6). Its red
  dimensions are mandatory.
- **p7 / p23 / p18** — measured off the worked examples, which are drawn 1:1: page 7
  (empty fields), page 23 (no amount, no payer), page 18 (amount and payer present).
- Measured text values are **glyph positions** and therefore sit a few tenths below and
  right of the nominal coordinate, by the font's leading and left side bearing. Raster
  measurement is good to about ±0.3 mm.

**Status column.** `=` the implementation matches, `≠` it does not, `?` not settled.

Vertical grid
-------------

Both parts divide into fixed bands that add up to 105 mm:

| Band | Receipt | Payment part |
|---|---|---|
| top margin | 5 | 5 |
| title | 7 | 7 |
| information | 56 (12 … 68) | — |
| QR code incl. gaps | — | 5 + 46 + 5 (12 … 68) |
| information column | — | 63 (5 … 68), beside the title |
| amount | 14 (68 … 82) | 22 (68 … 90) |
| acceptance point | 18 (82 … 100) | — |
| further information | — | 10 (90 … 100) |
| bottom margin | 5 | 5 |

The information column of the payment part starts at the top margin, next to the title,
not below it — confirmed by the worked examples, whose columns start at 5 and reach at
most 67.

Empfangsschein (receipt)
------------------------

Text is inset by the outer print border, 5 mm by default and adjustable with
`TCPDF::setEsrOuterBorder()`; the columns below assume the default. The prescribed fill-in
fields are anchored to the 5 mm margin regardless of that setting.

| Element | x | y | w | h | Source | Status |
|---|---|---|---|---|---|---|
| Title "Empfangsschein", 11 pt bold | 5 | 5 | 52 | — | Grid | = |
| Information blocks, 8 pt / 6 pt bold headings | 5 | 12 | 52 | ≤ 56 | Grid | = |
| Heading "Zahlbar durch" | 5 | follows the blocks | 52 | — | p18 | = |
| Heading "Zahlbar durch (Name/Adresse)" (no payer) | 5 | follows the blocks | 52 | — | p23 | = |
| **Payer field** (no payer) | 5 | follows the heading | **52** | **20** | p7 | = |
| Label "Währung", 6 pt bold | 5 | 68 | 22 | — | Grid, p23 | = |
| Value "CHF", 8 pt | 5 | 71.10 | 22 | — | p23 | = |
| Label "Betrag", with amount | 27 | 68 | 30 | — | p18 | = |
| Label "Betrag", without amount | 17.3 | 68 | 30 | — | p7, p23 | = |
| Amount value, 8 pt | 27 | 71.10 | 30 | — | p18 | = |
| **Amount field** (no amount) | 27 | 69.31 | **30** | **10** | p7, p23 | = |
| Label "Annahmestelle", 6 pt bold, right-aligned | 5 | 82 | 52 | 18 | Grid, p23 | = |

Zahlteil (payment part)
-----------------------

| Element | x | y | w | h | Source | Status |
|---|---|---|---|---|---|---|
| Title "Zahlteil", 11 pt bold | 67 | 5 | 148 | — | Grid | = |
| **QR code** | 67 | 17 | **46** | **46** | Grid | = |
| Swiss cross, centred on the code | 86.5 | 36.5 | 7 | 7 | Grid | = |
| Information column, 10 pt / 8 pt bold headings (smaller for long values, see below) | 118 | 5 | 87 | ≤ 63 | Grid | = |
| Heading "Zahlbar durch" | 118 | follows the blocks | 87 | — | p18 | = |
| Heading "Zahlbar durch (Name/Adresse)" (no payer) | 118 | follows the blocks | 87 | — | p23 | = |
| **Payer field** (no payer) | 118 | follows the heading | **65** | **25** | p7 | = |
| Label "Währung", 8 pt bold | 67 | 68 | 22 | — | Grid, p23 | = |
| Value "CHF", 10 pt | 67 | 71.88 | 22 | — | p23 | = |
| Label "Betrag", with amount | 89 | 68 | 30 | — | p18 | = |
| Label "Betrag", without amount | 81.7 | 68 | 30 | — | p7, p23 | = |
| Amount value, 10 pt | 89 | 71.88 | 30 | — | p18 | = |
| **Amount field** (no amount) | 78 | 73.30 | **40** | **15** | p7, p23 | = |

Separators
----------

| Element | x | y | w | h | Source | Status |
|---|---|---|---|---|---|---|
| Fold line, horizontal | 0 | 0 | 210 | — | Grid | = |
| Split between the parts, vertical | 62 | 0 | — | 105 | Grid | = |
| Scissors glyph, above the fold | 5 | −5 | 5 | — | — | = |

Corner marks
------------

Every fill-in field is drawn as four corner marks, never as a full rectangle:

| Property | Value | Source |
|---|---|---|
| Arm length, horizontal and vertical | 3 × 3 | Style Guide, "Präzise Masse für Leerfelder" |
| Stroke width | 0.75 pt = 0.2646 mm | same |

Line advances inside the information blocks
-------------------------------------------

Measured off the reference layout on page 9, which sets its values at 10 pt, and applied
as ratios of the type size so the receipt's smaller type follows:

| Step | Reference at 10 pt | Ratio |
|---|---|---|
| Heading to its first value | 9.10 pt | 0.89 |
| Value to value | 11.00 pt | 1.10 |
| Last value to the next heading | 23.90 pt | 1.10 + 1.31 |

Two steps outside the blocks are wider than the heading advance, and were once wrongly set
to it:

| Step | Receipt | Payment part | Ratio |
|---|---|---|---|
| "Währung" / "Betrag" label to its value | 3.18 | 3.89 | 1.10 |
| "Zahlbar durch" heading to the fill-in field | 3.56 | 4.49 | 1.55 |

Measured off page 23 between cap heights, and between the heading's cap height and the
field's stroke. Both parts agree on the ratio, so it carries across the type sizes.

The "Währung" label and the "CHF" value are drawn into the whole span up to the amount
column (22 mm at the default border): the bold label is 12.23 mm wide at 8 pt, and a box
narrower than its text makes the engine break the word.

Long values
-----------

Lines wider than their column are broken between words, or inside a word wider than the
column. When the broken blocks no longer fit the height reserved for them (56 mm in the
receipt, 63 mm in the payment part), the renderer applies the measures the Implementation
Guidelines allow, in this order:

1. **Smaller type, payment part only.** Chapter 3.4 lets its headings and values range
   from 6 to 10 pt, headings 2 pt below their values. The part steps down from 10/8 pt in
   0.5 pt steps to 8/6 pt, and the "Währung" / "Betrag" labels and the amount follow, as
   the "Amount" and "Details" headings must be the same size. The receipt is fixed at
   8/6 pt and skips this step.
2. **Shorter additional information.** "Zusätzliche Informationen" gives up lines from the
   end and is marked with "..." (chapter 3.5.4).
3. **Shorter names and address lines.** Names are held to two lines and every other value
   to one, each marked with "..." where it is cut (chapters 3.5.4 and 3.6.2 allow
   truncating the names).

A bill that fits at the standard size is drawn exactly as before. Only the printed text is
shortened - the Swiss QR Code always carries the complete values.

Known residual
--------------

Text sits 0.3 to 1.4 mm lower than the reference, proportional to the type size: the Style
Guide places a line's **cap height** on the grid, while `drawText()` places the **top of
the line box** there. A difference in typesetting convention rather than in geometry, and
not currently corrected — doing so means offsetting every text placement by its own
leading.

[Return to the index.](index.md)
