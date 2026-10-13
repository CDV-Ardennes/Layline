---
version: 1
slug: "templates-chat-index-html-twig"
primary_target: "templates/chat/index.html.twig"
related_targets: ["assets/styles/app.css","assets/controllers/chat_controller.js"]
---

# Surface: chat page (templates/chat/index.html.twig)

Mode: Operate. Users: all race officials and organisers, on a phone aboard, at a jury desk, drafting AC/IC, studying. Job: ask a rules question, read a sourced ruling, follow progress of long tool runs, copy/download drafted AC/IC. Includes empty-state onboarding: role tabs (Jury, Comité de course, Comité technique, Organisateur) with suggested questions.

Constraints: keep Stimulus chat controller behaviour (Mercure streaming, progress steps, history rendering, markdown actions). French UI. Light + dark. Sunlight legible; 44px+ touch targets.

## Direction contract

THESIS: The chat is the committee's race sheet: every exchange is an entry with its time and cited references in a margin column, then the question and the ruling. Refuses grey-ground rounded bubbles and a centred lone-accent chat.

OWN-WORLD: White sheet, form-blue (#123a6b header band, #2f6fb5 printed rules) owning the header and margin column; graphite ink text; signal red only for the send action and errors; highlight yellow behind cited rule numbers. Atkinson Hyperlegible Next for text, Barlow Condensed for margin figures and column heads, tabular figures. Hairline seams, no shadows. Dark: night-blue sheet, chalk-blue rules.

STORY: The referee sees at once this is a rules sheet, picks a role, taps a suggested question or types, watches tool steps logged with times in the margin, reads a ruling with its sources, keeps going on the next row.

FIRST VIEWPORT: Blue band 72px: CDV logo slot, iArbitre + subtitle, date of sheet, "Nouvelle feuille". Below, a 1000px sheet: column heads "Heure · Réf." / "Question et décision", 120px margin column + entry column. Composer pinned as the last row, red Envoyer. Mobile: margin folds into a line above each entry.

FORM: Feuille de course (race committee sheet), candidate 7 of 7, seed key 541513b5. Signature move: margin log — times and cited-rule chips beside each entry; progress steps logged with times, solid line done, dashed in progress.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

Raises: hairline seams + tabular figures (console); one strict column grid everywhere (Crouwel); colour committed at page scale (zoo map); state as line form (spectral rail).

## Home (empty state at /)

Structure chosen on the surface round (seed e8842067, card "Question en tête", sketch .impeccable/mocks/home/band.html): the form-blue band continues into a drenched hero holding the heading, the coverage line and one large question field with red Envoyer; below, four ruled role columns (Jury, Comité de course, Comité technique, Organisateur), three suggested questions each, then a caution note. Not the sheet grid: the sheet appears only after the first question, when the question field moves to become its last row. Heading up to 2.75rem is the one deliberate exception to the 28px ceiling, home only.
