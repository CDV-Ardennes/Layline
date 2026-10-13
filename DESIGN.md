---
name: iArbitre
description: The race committee's sheet, as a rules assistant for sailing officials.
colors:
  sheet-white: "#ffffff"
  graphite-ink: "#1d232b"
  slate-muted: "#556173"
  form-blue: "#123a6b"
  band-ink: "#ffffff"
  band-muted: "#c4d6ee"
  printed-rule-blue: "#2f6fb5"
  soft-rule: "#cbdaec"
  chip-wash: "#e7eff9"
  chip-ink: "#123a6b"
  highlighter-yellow: "#fff0a3"
  signal-red: "#c8201a"
  signal-ink: "#ffffff"
  focus-blue: "#2f6fb5"
  night-sheet: "#0d1a2b"
  night-ink: "#e7edf5"
  night-muted: "#a2b2c7"
  night-band: "#173f6e"
  night-band-muted: "#9fb9da"
  chalk-rule: "#4f84c8"
  night-soft-rule: "#22395a"
  night-chip: "#16304f"
  night-chip-ink: "#cfe0f5"
  night-highlighter: "#5a4a0a"
  night-signal-red: "#d63a31"
  night-focus: "#8fb8ec"
typography:
  display:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "clamp(2rem, 1.35rem + 2.2vw, 2.75rem)"
    fontWeight: 700
    lineHeight: 1.12
    letterSpacing: "-0.01em"
  headline:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.375rem"
    fontWeight: 700
    lineHeight: 1.15
  title:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 700
    lineHeight: 1.55
  lede:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 400
    lineHeight: 1.55
  body:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 400
    lineHeight: 1.55
  body-small:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.55
  question:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.45
  button:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 700
  figure:
    fontFamily: "Barlow Condensed, Atkinson Hyperlegible Next, sans-serif"
    fontSize: "1.375rem"
    fontWeight: 600
    lineHeight: 1
    fontFeature: "\"tnum\" 1"
  column-head:
    fontFamily: "Barlow Condensed, Atkinson Hyperlegible Next, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1
    letterSpacing: "0.12em"
  role-head:
    fontFamily: "Barlow Condensed, Atkinson Hyperlegible Next, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 600
    lineHeight: 1.2
    letterSpacing: "0.12em"
  margin-label:
    fontFamily: "Barlow Condensed, Atkinson Hyperlegible Next, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 500
    letterSpacing: "0.1em"
  ref-chip:
    fontFamily: "Barlow Condensed, Atkinson Hyperlegible Next, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1.25
rounded:
  hairline: "2px"
  chip: "3px"
  control: "4px"
  seal: "50%"
spacing:
  xs: "0.25rem"
  sm: "0.5rem"
  md: "0.75rem"
  lg: "1rem"
  entry-inset: "1.75rem"
  row: "3.5rem"
  margin-column: "8.5rem"
  sheet: "62.5rem"
components:
  band:
    backgroundColor: "{colors.form-blue}"
    textColor: "{colors.band-ink}"
    height: "4.5rem"
  button-band:
    backgroundColor: "{colors.form-blue}"
    textColor: "{colors.band-ink}"
    typography: "{typography.button}"
    rounded: "{rounded.control}"
    padding: "0 1rem 0 0.75rem"
    height: "2.75rem"
  button-send:
    backgroundColor: "{colors.signal-red}"
    textColor: "{colors.signal-ink}"
    rounded: "{rounded.control}"
    padding: "0 1.375rem 0 1.125rem"
    height: "3.5rem"
  button-outline:
    backgroundColor: "{colors.sheet-white}"
    textColor: "{colors.printed-rule-blue}"
    typography: "{typography.button}"
    rounded: "{rounded.control}"
    padding: "0 1rem 0 0.75rem"
    height: "2.75rem"
  button-outline-hover:
    backgroundColor: "{colors.chip-wash}"
  input-composer:
    backgroundColor: "{colors.sheet-white}"
    textColor: "{colors.graphite-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.control}"
    padding: "0.75rem 0.875rem"
    height: "3.5rem"
  chip-ref:
    backgroundColor: "{colors.chip-wash}"
    textColor: "{colors.chip-ink}"
    typography: "{typography.ref-chip}"
    rounded: "{rounded.chip}"
    padding: "0.125rem 0.4375rem"
  mark-rule:
    backgroundColor: "{colors.highlighter-yellow}"
    textColor: "{colors.graphite-ink}"
    rounded: "{rounded.hairline}"
    padding: "0 0.2em"
  hero-home:
    backgroundColor: "{colors.form-blue}"
    textColor: "{colors.band-ink}"
    typography: "{typography.display}"
    padding: "clamp(2.5rem, 7vh, 4.5rem) max(1rem, (100% - 62.5rem) / 2) clamp(2.75rem, 7vh, 4.25rem)"
  input-composer-home:
    backgroundColor: "{colors.sheet-white}"
    textColor: "{colors.graphite-ink}"
    typography: "{typography.lede}"
    rounded: "{rounded.control}"
    padding: "1.125rem 1.25rem"
    height: "4.5rem"
  button-send-home:
    backgroundColor: "{colors.signal-red}"
    textColor: "{colors.signal-ink}"
    rounded: "{rounded.control}"
    padding: "0 1.75rem 0 1.5rem"
    height: "4.5rem"
  role-head:
    textColor: "{colors.printed-rule-blue}"
    typography: "{typography.role-head}"
    padding: "0 0 0.5rem"
  question-row:
    textColor: "{colors.graphite-ink}"
    typography: "{typography.question}"
    padding: "0.75rem 0.25rem 0.75rem 0"
    height: "3.5rem"
  question-row-hover:
    backgroundColor: "{colors.chip-wash}"
    padding: "0.75rem 0.25rem 0.75rem 0.5rem"
  note-caution:
    textColor: "{colors.slate-muted}"
    typography: "{typography.body-small}"
    width: "60ch"
---

# Design System: iArbitre

## Overview

**Creative North Star: "The Race Committee Sheet"**

Every screen is a printed form the committee fills in on the water: a white sheet, a form-blue header band, a margin column ruled in printed blue, and rows below waiting for the next entry. The conversation is not a stream of bubbles; it is a log. Each exchange is an entry with its time, its kind and its cited references in the margin, then the question or the ruling in the main column. Empty rows keep running down to the composer, which is simply the next blank row. Before the first question there is no sheet yet: the band continues into a drenched blue hero that asks the question, and the field moves down onto the sheet once it is asked.

The system is built for officials reading in glare, on a phone in one hand, or at a jury desk with long rulings. Density is moderate and legibility is absolute: a hyperlegible text face at 17px, a condensed face reserved for figures and column heads, tabular numerals everywhere a time or reference appears. Colour is committed at page scale: form blue owns the band and the rules, and two small accents each have exactly one job. Depth comes from hairline seams, never shadows.

Dark mode is the same sheet at night: a night-blue ground, chalk-blue rules, the band kept as form blue. The thesis rejects grey-ground rounded chat bubbles and a centred lone-accent chat layout.

**Key Characteristics:**
- One strict two-column grid (margin column + entry column) shared by column heads, entries and composer.
- An empty page at "/" that is not yet a sheet: the band drenches down into a form-blue hero holding the question field, then four ruled role columns of suggested questions. The first question removes it and the field becomes the sheet's last row.
- Form blue at page scale; signal red and highlighter yellow as single-purpose accents.
- Atkinson Hyperlegible Next for words, Barlow Condensed for figures and column heads, tabular figures.
- Hairline and 2px rules as the only structure; no shadows.
- State shown as line form: solid line for a finished step, animated dashed line for the running one.

## Colors

A white form printed in two blues, with a red stamp and a yellow highlighter.

### Primary
- **Form Blue** (`form-blue`): the header band and its continuation as the drenched home hero, the margin column figures, and the browser theme colour. It is the identity colour and is used at page scale, not as a sprinkled accent.
- **Printed Rule Blue** (`printed-rule-blue`): every structural rule (the margin column line, the 2px rules under the column heads and above the composer, table head rules), column head text, the role column heads with their 2px rule and the 1px rules between role columns, list markers, links, outline buttons, input strokes and the focus ring (`focus-blue` shares its value).

### Secondary
- **Signal Red** (`signal-red`, on `signal-ink`): the send button and error text only.

### Tertiary
- **Highlighter Yellow** (`highlighter-yellow`): behind cited rule numbers inside rulings and as the text selection colour. Nothing else.

### Neutral
- **Sheet White** (`sheet-white`): the page ground and the ground behind sticky heads, entries and the composer so ruled rows never show through; the home question field sits on the band as a plain white field. Also the backing of diagrams and flag images in both schemes, because they are drawn on white.
- **Graphite Ink** (`graphite-ink`): all body text and questions.
- **Slate Muted** (`slate-muted`): placeholders, entry kind labels, the home caution note, the sources line, progress text.
- **Soft Rule** (`soft-rule`): row seams between entries, empty ruled rows, table cell rules, image and code block borders.
- **Chip Wash** (`chip-wash`, with `chip-ink`): reference chips in the margin, inline code, hover wash on outline buttons and suggested question rows, and the fade-in of a new entry.
- **Band Muted** (`band-muted`): secondary text on the band (tagline, sheet date, the home coverage line) and the band button stroke; in dark it is also the 1.5px edge that keeps the home question field visible on the night band.

### Night scheme
Under `prefers-color-scheme: dark` the same roles swap to `night-sheet`, `night-ink`, `night-muted`, `night-band`, `night-band-muted`, `chalk-rule` (rules and focus-adjacent strokes), `night-soft-rule`, `night-chip`, `night-chip-ink`, `night-highlighter`, `night-signal-red` and `night-focus`. Margin column figures switch to `night-chip-ink` in this scheme.

### Named Rules
**The Form-Blue Ownership Rule.** Blue is the page's structure, not a highlight: band, margin, rules, column heads. New surfaces carry the band and the printed rules before they add any other colour.

**The Signal Red Rule.** Red marks the one action that sends and the text of a failure. It never decorates, never labels, never fills a second button.

**The Highlighter Rule.** Yellow sits only behind a cited rule number (and the user's selection). If it marks anything else, it stops meaning "this is a rule reference".

## Typography

**Display Font:** Atkinson Hyperlegible Next (with system-ui, sans-serif), self-hosted variable 200-800, roman and italic
**Body Font:** Atkinson Hyperlegible Next
**Label/Mono Font:** Barlow Condensed 500/600 (with Atkinson Hyperlegible Next fallback), self-hosted

**Character:** A text face designed for low-vision reading carries every word; a narrow, upright condensed face carries the figures and column heads the way a printed form does. The pairing reads as instrument plus handwriting-free paperwork.

### Hierarchy
- **Display** (700, `clamp(2rem, 1.35rem + 2.2vw, 2.75rem)`, 1.12, -0.01em, balanced wrap, 24ch): the home heading only. It is the single type step above 28px and exists only on the empty page at "/".
- **Lede** (400, 18px; 16px on phone): the home coverage line in band muted (40rem cap) and the text of the home question field (17px on phone).
- **Headline** (700, 22px, 1.15; 20px on phone): the product name in the band.
- **Title** (700, 18px, 1.55): the user's question in an entry, preserving line breaks.
- **Body** (400, 17px, 1.55): rulings and all running text; prose blocks capped at 42rem. Markdown headings inside rulings stay at body size (h1 at 20px), bold, 1.3.
- **Body small** (400, 15px): sources line, progress panel, document action labels, the home caution note.
- **Question** (400, 16px, 1.45): suggested questions in the home role columns.
- **Figure** (Barlow Condensed 600, 22px, 1, tabular; 18px on phone): entry and composer times in the margin.
- **Column head** (Barlow Condensed 600, 14px, 0.12em, uppercase): the sheet's column heads; table heads use the same face at 15px, 0.06em.
- **Role head** (Barlow Condensed 600, 15px, 1.2, 0.12em, uppercase, printed blue): the four role column heads on the home.
- **Margin label** (Barlow Condensed 500, 13px, 0.1em, uppercase): the entry kind in the margin column.
- **Ref chip** (Barlow Condensed 600, 14px, 1.25): cited references in the margin.

### Named Rules
**The Two Hands Rule.** Words are set in Atkinson; numbers, times, references and column heads are set in Barlow Condensed with tabular figures. Never set prose in the condensed face, never set a time in the text face.

**The No Hero Rule.** Nothing exceeds 28px, with one deliberate exception: the home heading (display, up to 2.75rem), which lives only on the empty page at "/" and disappears with it on the first question. The sheet, entries, rulings and any other surface stay at or under 28px; this is a working document, read at arm's length in glare, and size goes to body legibility. A second exception is a new decision, not a precedent.

## Layout

The conversation page is a vertical stack: band, sticky column heads, scrolling entries, sticky composer. Content sits on a centred sheet 62.5rem wide (`spacing.sheet`); the gutter is `max(1rem, (100% - sheet) / 2)` and the band extends edge to edge with the same gutter so its contents align with the sheet.

Every row inside the sheet uses one grid: an 8.5rem margin column (`spacing.margin-column`) and a fluid entry column. Column heads, entries and the composer all share it, so the margin rule runs unbroken from heads to composer. Below the last entry, empty ruled rows at a 3.5rem pitch (`spacing.row`) fill down to the composer.

**Home (empty state at "/").** The sheet is hidden and the page is band, hero, role columns, note. The band drops its sheet date and "Nouvelle feuille" and runs straight into the hero, a full-bleed form-blue block padded `clamp(2.5rem, 7vh, 4.5rem)` above and `clamp(2.75rem, 7vh, 4.25rem)` below with the page gutter at the sides: heading, coverage line (2rem below it), then the question field and red Envoyer in one 0.75rem-gapped row. Below, the role columns sit on a four-column grid inside the gutter, 2.5rem from the hero; columns pad 1.25rem with the outer edges flush. Each role spans four rows of one shared grid (head plus three questions) through `grid-template-rows: subgrid`, so question rules line up across all four columns. The caution note closes the page, 60ch wide, 2.5rem above and 2rem below. The home is not a sheet row and does not use the margin grid; it is removed whole when the sheet appears.

Rhythm: margin cells pad 1.125rem 1rem; entry bodies pad 1rem 1.75rem 1.25rem (`spacing.entry-inset` is the standard indent from the margin rule). Markdown blocks space at 0.75rem; small gaps at 0.25-0.5rem.

Phone (max-width 45rem): the gutter drops to 0, column heads and the ruled background disappear, and the margin column folds into a wrapping line above each entry (time, kind, chips in a row). The composer label/time is visually hidden and the send button collapses to its arrow (also on the home). On the home the hero pads 2rem 1rem 2.25rem, the coverage line drops to 16px, the field to 4rem and 17px, and the role columns stack into one column 1rem from the edges, each head 2rem below the previous column. The band shrinks to 3.75rem and drops the tagline and date. Composer bottom padding respects the safe-area inset. Touch targets stay at 44px (2.75rem) minimum; the send button, composer and suggested questions use 56px.

Tablet (max-width 64rem): the home role columns fold to two by two; the second-row heads gain 2rem above, and the column rule runs only between the pair.

The direction contract specified a 120px margin column; the build ships 136px (8.5rem) to fit the figures and chips. The build is normative.

### Named Rules
**The One Grid Rule.** Any new row on the sheet uses the margin-column + entry-column grid. Metadata (time, kind, references, step) belongs in the margin; content belongs in the entry column. The home is not a row of the sheet; it stands before the sheet exists and leaves no trace on it.

## Elevation & Depth

The system is flat. There are no shadows anywhere. Structure and layering come from rules: a 1px printed-blue margin line, 1px soft-rule seams between rows, 2px printed-blue rules under the sticky column heads and above the sticky composer. Sticky layers separate from scrolling content by an opaque sheet-white ground plus their 2px rule, not by elevation. The home hero is a flat drench of form blue continuing the band; it meets the white page at its edge, with no shadow or gradient. The only tonal shift is the chip wash, used for hover and for the brief fade-in of a new entry.

### Named Rules
**The Hairline Seam Rule.** If something needs separating, draw a rule. 1px for seams, 2px for the edges of fixed regions. No box-shadow, no blur, no lifted cards.

## Shapes

Square and form-like. Controls and framed blocks use a slight 4px corner (`rounded.control`): buttons, the composer field, the home question field, code blocks, images. Reference chips and inline code use 3px, the rule highlight 2px. The only full curve is the circular logo seal in the band (`rounded.seal`). Borders are 1.5px on interactive outlines (band button, outline buttons, composer field; the home field carries no stroke on the light band and a 1.5px band-muted edge in dark) and 1px or 2px on structural rules. There are no cards: entries are rows of the sheet, separated by seams.

## Components

### Buttons
Plain, firm, and labelled; icon plus text, 2.75rem minimum height.
- **Shape:** gently squared corners (4px).
- **Send (primary):** signal red fill, white arrow and "Envoyer" label, 3.5rem tall, stretches to the composer's height; hover brightens by 10%. On phone, the label is visually hidden and only the arrow shows.
- **Band button ("Nouvelle feuille"):** transparent on form blue, 1.5px band-muted stroke, bold 15px label with a plus icon; hover turns the stroke white and washes the fill white at 10%.
- **Outline (document actions "Copier" / "Télécharger"):** sheet-white fill, 1.5px printed-blue stroke and label; hover fills with chip wash.
- **Disabled:** 55% opacity with a wait cursor while an answer runs.
- **Motion:** colour and stroke transitions at 0.2s on the `cubic-bezier(.16, 1, .3, 1)` ease-out.

### Chips
- **Reference chips:** chip wash ground, chip ink text in Barlow Condensed 600 14px, 3px corners, stacked vertically in the margin column (wrapping in a row on phone). They hold cited rule and document references only.

### Inputs / Fields
- **Composer:** 1.5px printed-blue stroke, sheet-white ground, 4px corners, body type, grows with content from 3.5rem to 12rem (`field-sizing: content`). Placeholder in slate muted.
- **Focus:** the global 2px focus-blue outline, offset 0 on the composer and 2px elsewhere; on the band the outline turns white.

### Home (empty state at "/")
- **Hero:** the band continued as a drenched form-blue block, band ink text, focus ring in white. Holds the display heading ("Une question de règle, de procédure ou de rédaction ?"), the lede coverage line in band muted, and the home composer. Band date and "Nouvelle feuille" are hidden while the home shows.
- **Home composer:** the same form as the sheet composer, borderless on the band: a white field 4.5rem tall, 1.125rem text, padded 1.125rem 1.25rem, 4px corners; its margin cell (label, time) visually hidden. The red Envoyer stretches to the field height, 1.125rem, padded 0 1.75rem 0 1.5rem. In dark the field takes the night-sheet ground with a 1.5px night-band-muted edge so it never dissolves into the night band. Phone: 4rem field at 17px, arrow-only send.
- **Role columns:** four columns (Jury, Comité de course, Comité technique, Organisateur), each a role head over three suggested questions. The head is Barlow Condensed 600 15px uppercase in printed blue on a 2px printed-blue rule; columns are separated by 1px printed-blue rules; rows align across columns via subgrid.
- **Caution note:** one line of body small (15px) in slate muted, 60ch, reminding that rulings are generated and the cited rule must be checked.
- **Hand-off:** on the first question the field leaves the hero and is appended to the sheet as its last row (losing the home variant), the home is removed, the sheet is revealed and the band regains its date and "Nouvelle feuille". The field is moved, never duplicated.

### Suggested question rows
The column variant of the question row, the only one that ships: full column width, 3.5rem minimum, 16px/1.45 text padded 0.75rem 0.25rem 0.75rem 0, separated by soft-rule seams, with a printed-blue arrow aligned to the first line. On hover the row washes with chip wash and its text slides in 0.5rem (0.25s ease-out). Tapping asks the question as is.

### Margin log (signature)
Each entry's margin cell carries its time (figure style, form blue; night-chip-ink in dark), its kind (margin label style, slate muted) and its reference chips. A new entry fades in from chip wash over 1.6s.

### Progress log (signature)
While tools run, steps are logged as a four-column grid: a line marker, the step's time (Barlow Condensed 500 16px, tabular), the label, the elapsed time. A finished step has a solid 2px printed-blue line; the running step is bold ink with a dashed line that marches continuously. Under reduced motion the march and the entry fade are removed.

### Rulings
Markdown inside entries: printed-blue list markers and links, blockquotes with a 1px printed-blue left rule, tables with Barlow Condensed uppercase heads on a 2px blue rule and soft-rule cell seams, cited rule numbers on the highlighter, and a closing "Sources :" line in slate muted 15px above a soft-rule seam. Images (diagrams, flags) sit on white with a soft-rule border and 4px corners, capped at 22rem tall; race-signal flags cap at 16rem wide.

## Do's and Don'ts

### Do:
- **Do** put every new row on the margin-column + entry-column grid (8.5rem margin, 1.75rem entry indent).
- **Do** set times, references and column heads in Barlow Condensed with tabular figures.
- **Do** separate with rules: 1px seams, 2px edges of sticky regions, printed blue for structure and soft rule for rows.
- **Do** keep touch targets at 2.75rem minimum and the primary action at 3.5rem.
- **Do** keep sticky layers opaque on the sheet ground so the ruled rows never bleed through.
- **Do** back diagrams and flag images with white in both schemes.
- **Do** hand off from the home to the sheet by moving the question field onto the sheet, never by rendering a second field.
- **Do** show running state as line form (solid done, dashed running) and drop the animation under reduced motion.

### Don't:
- **Don't** use grey-ground rounded chat bubbles or a centred lone-accent chat layout.
- **Don't** use box-shadow or blur for depth.
- **Don't** use signal red for anything but the send action and errors.
- **Don't** use highlighter yellow for anything but cited rule numbers and selection.
- **Don't** round controls beyond 4px; the circular logo seal is the only full curve.
- **Don't** set prose in Barlow Condensed or go above 28px anywhere but the home heading.
