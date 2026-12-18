# Product

<!-- impeccable:product-schema 1 -->

## Platform

web (responsive; phone use on the water is a first-class case)

## Stack

Symfony 8.2 + Twig, Stimulus, AssetMapper/importmap, plain CSS (`assets/styles/app.css`). No CSS framework, no build step. Answers stream through Mercure.

## Users

All FFVoile race officials: jury (rules interpretation, hearings), race committee (on-water operations, signals, timings), technical committee, results officers, plus event organisers drafting notices of race (AC) and sailing instructions (IC).

Usage scenes, all confirmed:
- phone on a jury or committee boat (glare, wet hands, one hand, short questions);
- laptop in the jury room or at a desk (long answers, rule citations, hearings);
- organiser drafting AC/IC (long Markdown documents to copy, or download as Markdown or PDF, with course diagrams);
- training and study (referees learning rules and browsing cases).

## Purpose

Layline is a French-language assistant that answers race officials' questions from the Racing Rules of Sailing (RCV 2025-2028), the World Sailing case book, FFVoile prescriptions and referee documents (judges manual, CCA directives, race management guides), citing its sources, and drafts AC/IC from the FFVoile templates.

Mechanism: retrieval over the official texts (pgvector) plus tools that read exact rules, cases, annexes and document sections; the model must cite, never invent.

## Brand

- Provided by the Comité Départemental de Voile des Ardennes (CD Voile Ardennes). The look follows the committee's own course decks: white pages, the logo in colour on white, navy titles and question bands, pale blue cards, navy number badges, the sail curves cropped on the left edge. Logo and sail in `assets/images/`. The deck ("Séance 1", CRR preparation) is the reference when in doubt.
- FFVoile-adjacent: should feel at home in the federation's world, without copying the FFVoile logo or claiming to be an official FFVoile product.
- Name: Layline.

## Content and voice

- All UI text in French. Code and identifiers in English.
- Answers are Markdown: headings, lists, tables, rule citations, a "Sources :" line, race-signal flag images and diagrams served from `/media/`, course diagrams drawn by Layline (SVG, owner-only), and full AC/IC documents in a ```markdown block with Copier / Télécharger (.md) / Télécharger (PDF) buttons. The PDF is printed by Gotenberg from the last stored draft, not from the model's copy.
- Progress steps are shown while tools run (« Lecture de la règle 18… »); answers can take one to two minutes.

## Constraints

- Readable in direct sunlight on a phone; large touch targets.
- Light and dark schemes (follows the system).
- Model output is untrusted: rendered through DOMPurify; only `/media/` images.
