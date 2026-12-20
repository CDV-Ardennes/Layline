---
name: Layline
description: A rules assistant for sailing officials, set like the CD Voile Ardennes course decks.
colors:
  page-white: "#ffffff"
  deck-ink: "#1d232b"
  slate-muted: "#5d6878"
  deck-navy: "#12417a"
  navy-hover: "#0e3566"
  navy-ink: "#ffffff"
  deck-blue: "#1b5a9e"
  sail-cyan: "#2e8fd6"
  card-blue: "#e9f2fb"
  card-edge: "#a9d2f0"
  field-edge: "#5b8fc6"
  line: "#d9e6f3"
  alert-red: "#c52a2e"
  alert-wash: "#fce9ea"
  focus-blue: "#1b5a9e"
  night-page: "#0b1f3d"
  night-ink: "#e9f0f8"
  night-muted: "#a7b8cf"
  night-title: "#ffffff"
  night-navy: "#1d5aa3"
  night-navy-hover: "#2466b5"
  night-blue: "#7cc2ec"
  night-cyan: "#3ebeeb"
  night-card: "#13325c"
  night-card-edge: "#2b578c"
  night-field-edge: "#4d7fb8"
  night-line: "#1c3a63"
  night-alert: "#f2827d"
  night-alert-wash: "#3a1620"
  night-focus: "#7cc2ec"
  night-hero-muted: "#c7d9ef"
typography:
  display:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "clamp(2.125rem, 1.4rem + 2.4vw, 3rem)"
    fontWeight: 700
    lineHeight: 1.1
    letterSpacing: "-0.01em"
  wordmark:
    fontFamily: "Barlow Condensed, Atkinson Hyperlegible Next, sans-serif"
    fontSize: "1.875rem"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "0.005em"
  lede:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.1875rem"
    fontWeight: 400
    lineHeight: 1.55
  question:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 600
    lineHeight: 1.5
  title:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 700
    lineHeight: 1.3
  body:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.0625rem"
    fontWeight: 400
    lineHeight: 1.55
    fontFeature: "\"tnum\" 1"
  prompt:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.45
  button:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 700
  body-small:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.55
  meta:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.3
  badge:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 700
    lineHeight: 1.2
rounded:
  inline: "4px"
  badge: "5px"
  card: "8px"
spacing:
  xs: "0.25rem"
  sm: "0.5rem"
  md: "0.875rem"
  lg: "1.25rem"
  xl: "2rem"
  touch: "2.75rem"
  field: "3.5rem"
  sail: "15rem"
  measure: "44rem"
  column: "52rem"
  sheet: "62.5rem"
components:
  band:
    backgroundColor: "{colors.page-white}"
    textColor: "{colors.deck-navy}"
    padding: "0.625rem max(1rem, (100% - 62.5rem) / 2)"
    height: "4.5rem"
  logo-plate-night:
    backgroundColor: "{colors.page-white}"
    rounded: "{rounded.badge}"
    padding: "0.25rem 0.5rem"
    height: "3.125rem"
  button-send:
    backgroundColor: "{colors.deck-navy}"
    textColor: "{colors.navy-ink}"
    rounded: "{rounded.card}"
    padding: "0 1.375rem 0 1.125rem"
    height: "3.5rem"
  button-send-hover:
    backgroundColor: "{colors.navy-hover}"
  button-send-home:
    backgroundColor: "{colors.deck-navy}"
    textColor: "{colors.navy-ink}"
    rounded: "{rounded.card}"
    padding: "0 1.75rem 0 1.5rem"
    height: "4.5rem"
  button-outline:
    backgroundColor: "{colors.page-white}"
    textColor: "{colors.deck-navy}"
    typography: "{typography.button}"
    rounded: "{rounded.card}"
    padding: "0 1rem 0 0.75rem"
    height: "2.75rem"
  button-outline-hover:
    backgroundColor: "{colors.card-blue}"
  input-composer:
    backgroundColor: "{colors.page-white}"
    textColor: "{colors.deck-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.card}"
    padding: "0.8125rem 1rem"
    height: "3.5rem"
  input-composer-home:
    backgroundColor: "{colors.page-white}"
    textColor: "{colors.deck-ink}"
    rounded: "{rounded.card}"
    padding: "1.125rem 1.25rem"
    height: "4.5rem"
  hero-home:
    backgroundColor: "{colors.page-white}"
    textColor: "{colors.deck-navy}"
    typography: "{typography.display}"
    padding: "clamp(3rem, 8vh, 5rem) max(1rem, (100% - 62.5rem) / 2) clamp(3rem, 7vh, 4.5rem) 17.5rem"
  role-card:
    backgroundColor: "{colors.card-blue}"
    textColor: "{colors.deck-blue}"
    typography: "{typography.title}"
    rounded: "{rounded.card}"
    padding: "1.125rem 1rem 0.5rem"
  role-question:
    textColor: "{colors.deck-ink}"
    typography: "{typography.prompt}"
    padding: "0.75rem 0.25rem"
    height: "3.5rem"
  role-question-hover:
    padding: "0.75rem 0.25rem 0.75rem 0.625rem"
  question-band:
    backgroundColor: "{colors.deck-navy}"
    textColor: "{colors.navy-ink}"
    typography: "{typography.question}"
    rounded: "{rounded.card}"
    padding: "1.125rem 1.5rem"
  badge-ref:
    backgroundColor: "{colors.deck-navy}"
    textColor: "{colors.navy-ink}"
    typography: "{typography.badge}"
    rounded: "{rounded.badge}"
    padding: "0.1875rem 0.5rem"
  mark-rule:
    backgroundColor: "{colors.card-blue}"
    textColor: "{colors.deck-blue}"
    rounded: "{rounded.inline}"
    padding: "0.05em 0.3em"
  card-quote:
    backgroundColor: "{colors.card-blue}"
    textColor: "{colors.deck-ink}"
    rounded: "{rounded.card}"
    padding: "0.875rem 1.125rem"
  table-head:
    backgroundColor: "{colors.deck-navy}"
    textColor: "{colors.navy-ink}"
    typography: "{typography.button}"
    padding: "0.5rem 0.875rem"
  error-card:
    backgroundColor: "{colors.alert-wash}"
    textColor: "{colors.deck-ink}"
    rounded: "{rounded.card}"
    padding: "1rem 1.25rem"
    width: "44rem"
  colophon:
    textColor: "{colors.slate-muted}"
    typography: "{typography.meta}"
    padding: "1rem 0 1.5rem"
  colophon-link:
    textColor: "{colors.deck-blue}"
    typography: "{typography.meta}"
  drawer:
    backgroundColor: "{colors.page-white}"
    textColor: "{colors.deck-ink}"
    width: "24rem"
  drawer-entry:
    textColor: "{colors.deck-ink}"
    rounded: "{rounded.card}"
    padding: "0.625rem 0.75rem"
    height: "2.75rem"
  drawer-entry-current:
    backgroundColor: "{colors.card-blue}"
    textColor: "{colors.deck-navy}"
---

# Design System: Layline

## Overview

**Creative North Star: "The Course Deck"**

Layline is set like the course decks of the Comité Départemental de Voile des Ardennes: white slides, navy titles, the committee's logo in colour at the top right, pale blue cards, navy badges, and the sail curves of the cover cropped on the left edge. The home is the deck's cover slide: the sail curves, a navy heading, a grey lede, then the question field. The conversation is a run of exam slides: each question sits in a navy band, the answer follows on white, cited rules are boxed in pale blue like the deck's answer letters, and the references travel above each entry as navy badges like the deck's VHF channel badges.

The identity is borrowed, not invented. The palette is sampled from the deck, the logo is the committee's own artwork in colour, and the one face that is not the text face is the heavy slanted Barlow Condensed of the "Layline" wordmark, echoing the lettering of the logo beside it. Everything else is set in Atkinson Hyperlegible Next, chosen over the deck's Arial because the app is read in sunlight on the water, on a phone in one hand.

Density is calm: one centred column, generous padding, 17px body, 8px corners. Depth is flat: tonal cards and hairlines, no shadows. Dark mode is the deck's divider slides: a deep navy page lit by the sail blues, with the logo kept on a white plate.

**Key Characteristics:**
- White pages and a white header; the colour logo sits on white at the right, "Layline" in navy at the left.
- Navy for titles, question bands, the send button, reference badges and table heads; blue for card titles, links, rule boxes and list markers.
- Pale blue cards (role cards, quotes, code, zebra rows, rule boxes) as the only containers.
- The sail curves of the cover as the single decorative motif, cropped on the left edge of the home.
- Atkinson Hyperlegible Next for every word; Barlow Condensed 700 italic for the wordmark alone.
- Two radii: 8px for cards, bands, fields and buttons; 5px for badges and the logo plate.
- Flat: no shadows anywhere.

## Colors

The deck's two blues on white, a pale blue for every card, and red kept back for alerts.

### Primary
- **Deck Navy** (`deck-navy`, 10.2:1 on white): the deck's title navy. Page and home titles, the question bands, the send button (hover `navy-hover`), reference badges, table head rows, the time in each entry line, outline button labels, and the browser theme colour.
- **Deck Blue** (`deck-blue`, 7.0:1 on white, 6.2:1 on card blue): the deck's card-title blue. Role card titles, links (including the colophon address), the text of rule boxes, list markers, the arrows of suggested questions, the caret and the focus ring (`focus-blue` shares its value).

### Secondary
- **Alert Red** (`alert-red`, on `alert-wash`, 4.8:1): failures only. The "Erreur" kind label in bold red, over a pink error card holding the message in ink.

### Tertiary
- **Sail Cyan** (`sail-cyan`): decoration only, the marching dash of the running progress step. At 3.5:1 on white it never carries text.

### Neutral
- **Page White** (`page-white`): the page, the header, the composer ground, the outline buttons, the field grounds, and the backing of diagrams and flags in both schemes (they are drawn on white). Also the colour of the separators inside role cards.
- **Deck Ink** (`deck-ink`, 15.8:1): running text, answers, suggested questions.
- **Slate Muted** (`slate-muted`, 5.7:1): the lede, the tagline, the sheet date, the entry line, the sources line, the caution note, the colophon's committee name, placeholders and progress text.
- **Card Blue** (`card-blue`): the deck's pale blue card. Role cards, quotes, code, zebra rows, rule boxes, hover of outline buttons.
- **Card Edge** (`card-edge`, 1.6:1, decorative): the text selection ground (with `night-page` ink) and the scrollbar thumb. Never a meaningful edge.
- **Field Edge** (`field-edge`, 3.4:1): the 1.5px stroke of fields and outline buttons; meets the 3:1 non-text contrast floor.
- **Line** (`line`): 1px hairlines under the header, above the composer, above the sources line and the colophon, horizontal rules, image borders.

### Night scheme
Under `prefers-color-scheme: dark` the roles swap to `night-page`, `night-ink` (14.3:1), `night-muted` (8.1:1), `night-title` (titles turn white), `night-navy` (bands, badges, send; white on it 6.9:1) with `night-navy-hover`, `night-blue` (8.4:1 on the page, 6.6:1 on cards), `night-cyan`, `night-card`, `night-card-edge`, `night-field-edge` (4.0:1), `night-line`, `night-alert` on `night-alert-wash` (6.3:1) and `night-focus`. The home hero takes a Deck Navy ground, the deck's divider slide, with `night-hero-muted` for its lede (7.1:1) and Night Blue as its field edge (5.2:1).

### Named Rules
**The Deck Palette Rule.** Every colour comes from the course deck. New surfaces use navy for what is asked or cited, blue for what is linked or labelled, pale blue for what is grouped; they do not add a hue.

**The Alert-Only Red Rule.** Red marks a failure and nothing else. No red button, no red accent, no red decoration.

**The Cyan Is Paint Rule.** Sail Cyan (3.5:1) and Card Edge (1.6:1) are decorative. Neither ever sets text or the only edge of a control.

**The Colour Logo Rule.** The CD Voile Ardennes logo is always in full colour on white: on the white header by day, on a white plate (5px corners) at night. It is never knocked out on navy; that version failed contrast. The FFVoile logo and partner logos are never used.

## Typography

**Display Font:** Atkinson Hyperlegible Next (with system-ui, sans-serif), self-hosted variable 200-800, roman and italic
**Body Font:** Atkinson Hyperlegible Next
**Wordmark Font:** Barlow Condensed 700 italic (with Atkinson Hyperlegible Next fallback), self-hosted, the "Layline" wordmark only

**Character:** One hyperlegible face carries every word at every size, in bold for titles and 600 for questions; the deck's Arial is replaced for sunlight legibility. The wordmark alone is heavy, condensed and slanted, like the lettering of the CD Voile logo it faces across the header.

### Hierarchy
- **Display** (700, `clamp(2.125rem, 1.4rem + 2.4vw, 3rem)`, 1.1, -0.01em, balanced, 22ch): the home heading, Deck Navy.
- **Wordmark** (Barlow Condensed 700 italic, 30px, 1; 26px on phone): "Layline" in the header, Deck Navy.
- **Lede** (400, 19px, 1.55; 16px on phone): the home coverage line in Slate Muted, 38rem cap.
- **Question** (600, 18px, 1.5; 17px on phone): the question inside its navy band, line breaks preserved.
- **Title** (700, 17px, 1.3): role card titles in Deck Blue; headings inside answers in Deck Navy (h2 19px, h1 22px), balanced.
- **Body** (400, 17px, 1.55, tabular figures): answers and running text; prose blocks capped at the 44rem measure.
- **Prompt** (400, 16px, 1.45): suggested questions in the role cards.
- **Button** (700, 15px): outline buttons and table heads. The send button uses 700 at 17px (18px on the home).
- **Body small** (400, 15px): the sources line, the caution note, the progress panel, the sheet date.
- **Meta** (400, 14px, 1.3): the entry line (time in 700 Deck Navy, then "· Question", "· Réponse" or "· Erreur"), the tagline, the colophon.
- **Badge** (700, 13px, 1.2): reference badges.

### Named Rules
**The One Face Rule.** Atkinson Hyperlegible Next sets every word. Barlow Condensed exists in one cut (700 italic) for one word, "Layline". Never set a title, figure or label in it.

**The No Kicker Rule.** No eyebrow or kicker label above a heading, even though the deck prints one above its titles. The entry line is metadata (time, kind, references), sentence case, never a section label.

## Layout

The page is a flex column: header, then either the home or the conversation. The header spans the viewport with a gutter of `max(1rem, (100% - 62.5rem) / 2)`, so its content aligns with a 62.5rem sheet: for a logged-in user the « Mes feuilles » outline button first, then the wordmark over its tagline, the sheet date and "Nouvelle feuille" next, the colour logo (2.75rem tall) at the right, a 1px line under it. On the home the date and the button are hidden.

**Home (the cover slide).** The hero sets the sail curves (`houle.svg`, traced from the deck cover) 15rem wide at the top left edge, with no margin; its min-height (28.25rem) is the sail's height, and the text starts 2.5rem clear of it (padding-left 17.5rem). Heading, lede 2rem above the field, then the field and Envoyer in one 0.75rem-gapped row. Below, four role cards on a four-column grid inside the gutter, 1rem apart, 2.5rem below the hero. Each card spans four rows of one shared grid (title plus three questions) with `grid-template-rows: subgrid`, so the questions line up across cards. Then the caution note (60ch, 2rem margins) and the colophon pushed to the bottom: a 1px line, committee name and web address spread on one baseline.

**Conversation (the exam slides).** One centred column of `column` (52rem) inside the gutter; prose, quotes, code, tables and error cards are capped at `measure` (44rem). Entries are 2rem apart (an answer 1.25rem below its question). The composer is sticky at the bottom with a 1px top line, its row capped at the same 52rem column.

Rhythm: answer blocks space at 0.875rem; headings 1.625rem above, 0.5rem below; small gaps 0.25-0.5rem. Touch targets are 2.75rem minimum; the send button, the field and suggested questions are 3.5rem.

Tablet (max-width 64rem): role cards fold to two by two, the second pair 1rem below.

Phone (max-width 45rem): the gutter drops to 0 and content sits 1rem from the edges. The header shrinks to 3.75rem, the logo to 2.25rem, the wordmark to 26px; the tagline, date and the word "feuille" drop. The hero pads 2rem 1rem 2.25rem 4.25rem and the sail slides left so only a 3rem sliver shows on the edge. Role cards stack to one column, 1rem apart. The send button keeps only its arrow (the label stays for screen readers). Composer and colophon bottom padding respect the safe-area inset.

### Named Rules
**The Single Column Rule.** The conversation is one centred column, read top to bottom like a slide. Metadata goes on the entry line above the content, not in a side column. The « Mes feuilles » drawer is no second column: it is a temporary layer over the page, opened on demand and closed to read, and the conversation under it stays one column.

## Elevation & Depth

The system is flat. There are no shadows. Grouping comes from tonal cards (Card Blue on white, Night Card on the night page) and separation from 1px Line hairlines. The sticky composer separates from the scrolling answers by an opaque white ground and its top hairline. The only motion of depth is a new entry rising 0.5rem from 40% opacity over 0.5s.

### Named Rules
**The Flat Slide Rule.** If something needs grouping, give it a pale blue card; if it needs separating, draw a 1px line. No box-shadow, no blur, no lifted card.

## Shapes

Softly squared, like the deck's cards. One radius (8px, `rounded.card`) for every block and control: role cards, question bands, quotes, code blocks, tables, images, error cards, fields and buttons. Badges and the night logo plate use 5px (`rounded.badge`); inline code and rule boxes 4px (`rounded.inline`). No pills, no circles. Strokes are 1.5px on interactive outlines (fields, outline buttons) and 1px on hairlines; inside role cards the questions are separated by 1.5px page-coloured lines, as the deck separates its card rows in white. The only curves are the sail's own artwork.

## Components

### Buttons
Firm and labelled: an icon (1.25rem stroked SVG, 1.75 stroke) plus text.
- **Shape:** 8px corners.
- **Send (primary, "Envoyer"):** Deck Navy fill, white arrow and label, 700 17px, stretches to the field height (max 3.5rem; full 4.5rem with 18px text on the home). Hover darkens to Navy Hover. Phone: arrow only. At night on the navy home hero it turns white with a Deck Navy label (10.2:1), like the divider slides' white number box, so the control keeps its edge; hover Card Wash.
- **Outline ("Nouvelle feuille", "Copier", "Télécharger (.md)"):** white ground, 1.5px Field Edge stroke, Deck Navy 700 15px label, 2.75rem tall; hover fills Card Blue.
- **Disabled:** 55% opacity with a wait cursor while an answer runs.
- **Motion:** background transitions at 0.2s on `cubic-bezier(.16, 1, .3, 1)`.

### Badges
- **Reference badges:** Deck Navy ground, white 700 13px, 5px corners, padded 0.1875rem 0.5rem, wrapping in a row after the entry's time and kind. Up to six, drawn from the answer's "Sources :" line and its rule boxes. They hold cited references only.

### Cards / Containers
- **Corner Style:** 8px.
- **Background:** Card Blue; Alert Wash for errors.
- **Shadow Strategy:** none (see Elevation & Depth).
- **Border:** none; cards are tonal.
- **Internal Padding:** 0.875rem to 1.25rem.

### Inputs / Fields
- **Composer:** white ground, 1.5px Field Edge stroke, 8px corners, body type, grows from 3.5rem to 12rem (`field-sizing: content`); placeholder in Slate Muted.
- **Home field:** same field at 4.5rem, 400 18px, padded 1.125rem 1.25rem (4rem and 17px on phone).
- **Focus:** the global 2px Focus Blue outline, offset 2px (1px on the composer field).

### Navigation
- **Header:** white, 4.5rem, 1px Line under it. "Layline" in the wordmark style over the tagline "Assistant des arbitres de voile · RCV 2025-2028" (14px, Slate Muted); the whole brand links to a new conversation. The colour logo closes the row on the right; at night it sits on a white plate 3.125rem tall.
- **« Mes feuilles » button:** logged-in users only, at the left of the header on the home and in a conversation. An outline button (three-line icon and « Mes feuilles »); on a phone the icon alone, the label kept for screen readers.
- **Drawer (« Mes feuilles »):** a modal `<dialog>` sliding from the left over the page (0.3s on `cubic-bezier(.16, 1, .3, 1)`, none with reduced motion), 24rem wide, full width on a phone. A white panel with a 1px Line on its right edge and no shadow; a Deck Navy scrim at 45% dims the page. Its head repeats the header's height with « Mes feuilles » (20px, 700, Deck Navy) and a 2.75rem close button. The list is fetched each time it opens. It groups the feuilles under « Aujourd'hui », « Hier », « 7 derniers jours » and « Plus anciennes » (14px, 700, Slate Muted). Each entry is a 2.75rem row: the title, or the first question until the title exists, clamped to two lines, then the time (today) or the date in 13px Slate Muted, and a 2.75rem delete icon that turns Alert Red on an Alert Wash. The feuille on screen is filled Card Blue, in bold Deck Navy. « Afficher plus » is a full-width outline button under the list. It closes on Escape, on a tap outside and on its close button, and gives the focus back to the header button.
- **Reference popover:** a tap on a cited reference (in the text, a margin badge, the "Sources :" line) opens its official text in a modal `<dialog>`: on a wide screen a 30rem white popover placed below the reference (above it when there is no room), 1px Line border, 8px corners, a soft navy shadow, no scrim; on a phone (≤ 45rem) a full-width bottom sheet with 12px top corners, a grab handle, a Deck Navy scrim at 45%, and its « Retour » and close buttons (2.75rem) at the bottom, within reach of the thumb. It shows only the cited part: a breadcrumb of the rule titles (14px Slate Muted, « › »), the citation in 18px Deck Navy bold with the title in Ink, the lead-in the paragraph completes in Slate Muted, the paragraph, sub-paragraphs indented 1.25rem per level; a rule with sub-rules lists them as 2.75rem rows in Deck Blue; the book closes it in 13px Slate Muted. Defined terms inside open their definition, « Retour » goes back. One at a time; it closes on Escape, on a tap outside and on its close button, and gives the focus back to the reference.
- **Delete confirmation:** a native modal `<dialog>` over the drawer, white with a 1px Line and 8px corners: « Supprimer cette feuille ? », « Elle ne pourra pas être récupérée. », then « Annuler » (outline, focused first) and « Supprimer » (Alert Red fill). The favicon is the logo's sail alone.

### Question band (signature)
The deck's exam question: Deck Navy band, 8px corners, white 600 18px text, padded 1.125rem 1.5rem (1rem 1.125rem on phone), full column width, line breaks preserved.

### Entry line (signature)
Above every question and answer: the time (700, Deck Navy), a centred dot, the kind ("Question", "Réponse", "Erreur" in bold Alert Red), then the reference badges, all 14px Slate Muted, wrapping, 0.625rem above the body.

### Answers
Markdown on white, prose capped at 44rem. Headings in Deck Navy; Deck Blue bold list markers; Deck Blue links underlined at 0.2em. Cited references that exist ("règle 18.2(b)", "RCV 61.1", "Annexe M", "cas 2", and each item of the "Sources :" line) are boxed: Card Blue ground, Deck Blue bold text, 4px corners; each one is a button that opens its official text. A reference that does not exist stays plain text. Defined terms the answer sets in italics (*engagés*) get a dotted Deck Blue underline and open their definition. Hit areas reach past the box, toward the 2.75rem target. Quotes and code are pale blue cards. Tables have a Deck Navy head row with white 700 15px, Card Blue on every other body row, 8px corners, horizontal scroll when wide. Images (diagrams, flags) sit on white with a 1px Line border and 8px corners, capped at 22rem tall (race-signal flags at 16rem wide). The closing "Sources :" line is a slide footer: 15px Slate Muted above a 1px Line, 1.25rem below the answer. A drafted notice of race or sailing instructions carries outline "Copier" and "Télécharger (.md)" buttons above its block.

### Error card
Alert Wash ground, 8px corners, padded 1rem 1.25rem, capped at 44rem; the entry line's kind reads "Erreur" in bold Alert Red.

### Progress panel
While tools run, steps are logged as a grid: a 1.5rem line marker, the time, the label, the elapsed time, 15px Slate Muted. A finished step has a solid 2px Deck Blue line; the running step is bold ink with a Sail Cyan dash that marches (1s linear). Under reduced motion the march and the entry rise are removed.

### Home
- **Hero:** the cover slide. The sail curves cropped on the left edge (decorative background, never an image with content), Deck Navy display heading, Slate Muted lede, then the home field and Envoyer. At night the hero is a Deck Navy slab with lighter lede, Night Blue field edge and a white Envoyer.
- **Role cards:** four Card Blue cards (Jury, Comité de course, Comité technique, Organisateur), each a Deck Blue title over three suggested questions in ink with a Deck Blue arrow, separated by 1.5px page-coloured lines, rows aligned across cards by subgrid. Hover washes the row white at 65% (6% at night) and slides its text in 0.375rem (0.25s). Tapping asks the question as is.
- **Caution note:** one 15px Slate Muted line, 60ch, reminding that answers are generated and the cited rule must be checked.
- **Colophon:** the slide footer. 1px Line on top; "Comité Départemental de Voile des Ardennes" in Slate Muted 14px, "www.cdv-ardennes.fr" in Deck Blue, underlined on hover. Stacks on phone.
- **Hand-off:** on the first question the home field is moved (never duplicated) under the conversation as the sticky composer, and the home is removed.

## Do's and Don'ts

### Do:
- **Do** take every colour from the deck palette: navy for questions, badges, send and table heads; blue for card titles, links and rule boxes; Card Blue for every card.
- **Do** keep the CD Voile Ardennes logo in full colour on white, on a white plate (5px corners) in dark mode.
- **Do** set every word in Atkinson Hyperlegible Next; keep body at 17px and prose at the 44rem measure.
- **Do** use 8px corners for cards, bands, fields and buttons, 5px for badges and the logo plate.
- **Do** keep fields and outline buttons on the 1.5px Field Edge stroke (3.4:1), and touch targets at 2.75rem minimum (3.5rem for send, field and suggested questions).
- **Do** show cited references as navy badges on the entry line and cited rules as pale blue boxes in the text.
- **Do** back diagrams and flags with white in both schemes.
- **Do** drop the entry rise and the marching dash under reduced motion.

### Don't:
- **Don't** use red for anything but alerts: no red send button, no red accent.
- **Don't** set text in Sail Cyan (3.5:1) or use Card Edge (1.6:1) as the only edge of a control.
- **Don't** knock the logo out on navy, and don't use the FFVoile logo or partner logos.
- **Don't** add eyebrow or kicker labels above headings, even though the deck uses one.
- **Don't** use Barlow Condensed for anything but the "Layline" wordmark.
- **Don't** use box-shadow or blur for depth.
- **Don't** round beyond 8px or use pills.
- **Don't** add a second decorative motif; the sail curves on the home are the only one.
