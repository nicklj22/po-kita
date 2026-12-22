---
version: alpha
name: Gagang
description: The look of PO-Kita, where Indonesian jastip sellers take pre-orders from one link and buyers order on a phone without an account
colors:
  primary: "#1b2540"
  secondary: "#646f58"
  tertiary: "#f66b1c"
  tertiary-hover: "#ff8f3f"
  neutral: "#e0e0e0"
  surface: "#ffffff"
  muted: "#525a6f"
  line: "#7b808d"
  secondary-soft: "#e9ede0"
  tertiary-soft: "#ffe9d9"
  error: "#af2c1f"
  error-soft: "#fee9e2"
  night: "#0d1323"
  night-muted: "#b8becb"
  night-secondary: "#b2bd9a"
  night-error: "#ffb3a3"
typography:
  display:
    fontFamily: Bricolage Grotesque
    fontSize: 84px
    fontWeight: 800
    lineHeight: 0.96
    letterSpacing: -0.04em
  display-phone:
    fontFamily: Bricolage Grotesque
    fontSize: 44px
    fontWeight: 800
    lineHeight: 0.98
    letterSpacing: -0.035em
  display-accent:
    fontFamily: Instrument Serif
    fontSize: 96px
    fontWeight: 400
    lineHeight: 0.9
    letterSpacing: -0.02em
  headline-lg:
    fontFamily: Bricolage Grotesque
    fontSize: 36px
    fontWeight: 800
    lineHeight: 1.05
    letterSpacing: -0.03em
  headline-md:
    fontFamily: Bricolage Grotesque
    fontSize: 24px
    fontWeight: 800
    lineHeight: 1.15
    letterSpacing: -0.02em
  title:
    fontFamily: Bricolage Grotesque
    fontSize: 18px
    fontWeight: 800
    lineHeight: 1.25
    letterSpacing: -0.01em
  body-lg:
    fontFamily: Bricolage Grotesque
    fontSize: 18px
    fontWeight: 400
    lineHeight: 1.5
  body-md:
    fontFamily: Bricolage Grotesque
    fontSize: 16px
    fontWeight: 400
    lineHeight: 1.55
  button:
    fontFamily: Bricolage Grotesque
    fontSize: 16px
    fontWeight: 800
    lineHeight: 1.2
  amount-lg:
    fontFamily: Bricolage Grotesque
    fontSize: 40px
    fontWeight: 800
    lineHeight: 1.05
    letterSpacing: -0.03em
  data:
    fontFamily: DM Mono
    fontSize: 15px
    fontWeight: 400
    lineHeight: 1.45
  label:
    fontFamily: DM Mono
    fontSize: 13px
    fontWeight: 400
    lineHeight: 1.35
    letterSpacing: 0.01em
rounded:
  sm: 10px
  md: 16px
  lg: 24px
  xl: 32px
  full: 9999px
spacing:
  xs: 4px
  sm: 8px
  md: 16px
  lg: 24px
  xl: 40px
  xxl: 72px
components:
  page:
    backgroundColor: "{colors.neutral}"
    textColor: "{colors.primary}"
    typography: "{typography.body-md}"
    padding: 12px
  window:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.surface}"
    typography: "{typography.display}"
    rounded: "{rounded.xl}"
    padding: "{spacing.xl}"
  nav-floating:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.primary}"
    rounded: "{rounded.lg}"
    padding: "{spacing.sm}"
    height: 64px
  sheet:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.primary}"
    rounded: "{rounded.xl}"
    padding: "{spacing.lg}"
  sheet-note:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.muted}"
    typography: "{typography.body-md}"
  arch:
    backgroundColor: "{colors.secondary}"
    textColor: "{colors.surface}"
    typography: "{typography.title}"
    rounded: "{rounded.full}"
  button-primary:
    backgroundColor: "{colors.tertiary}"
    textColor: "{colors.primary}"
    typography: "{typography.button}"
    rounded: "{rounded.full}"
    height: 48px
  button-primary-hover:
    backgroundColor: "{colors.tertiary-hover}"
    textColor: "{colors.primary}"
  button-secondary:
    backgroundColor: "{colors.neutral}"
    textColor: "{colors.primary}"
    typography: "{typography.button}"
    rounded: "{rounded.full}"
    height: 48px
  stepper-button:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.surface}"
    rounded: "{rounded.full}"
    size: 44px
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.primary}"
    typography: "{typography.body-md}"
    rounded: "{rounded.md}"
    padding: 12px
    height: 48px
  input-border:
    backgroundColor: "{colors.line}"
    height: 1px
  input-error:
    backgroundColor: "{colors.error-soft}"
    textColor: "{colors.error}"
    rounded: "{rounded.md}"
  chip-done:
    backgroundColor: "{colors.secondary-soft}"
    textColor: "{colors.primary}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
  chip-waiting:
    backgroundColor: "{colors.tertiary-soft}"
    textColor: "{colors.primary}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
  page-dark:
    backgroundColor: "{colors.night}"
    textColor: "{colors.surface}"
  sheet-dark:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.surface}"
    rounded: "{rounded.xl}"
  note-dark:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.night-muted}"
  chip-done-dark:
    backgroundColor: "{colors.night-secondary}"
    textColor: "{colors.primary}"
    rounded: "{rounded.sm}"
  error-dark:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.night-error}"
---

# Gagang

## Overview

*Gagang* means handle. PO-Kita's logo is a shopping bag, and the curve of its handle shapes everything here: products sit in arch-topped windows, buttons are pills, and pages are rounded sheets inside a frame. The curves are PO-Kita's own, not a general "friendly" radius.

Two styles are joined. **Gagang** gives the voice: chunky, warm letters and arches. **Jendela** (window) gives the frame: one large inset window at the top of a page, a menu that floats inside it, and small monospaced labels.

There are two kinds of reader. A buyer opens a link from a WhatsApp chat, on a phone, and has to trust a stranger with a down payment within a minute. A seller checks orders and proofs of payment for longer, often at night. So the buyer pages speak loudly once and then get out of the way, and the seller pages keep the shapes but lower the volume.

**What this gives up:** formality and density. A bank would not look like this, and a table with fifteen columns does not belong here.

**Status:** this file describes the target. Until the front end is changed to match, the code may look different.

## Colors

The five main colors were chosen by the project owner and are fixed. Space Indigo is the exact navy of the logo, and Pumpkin Spice sits between the logo's two oranges. Every other color was derived from those five.

- **Space Indigo (`primary`):** the ink and the window. All text in light mode, and the background of the one large window on a page.
- **Pumpkin Spice (`tertiary`):** the next step, and nothing else. One orange button on each screen. Text on it is always Space Indigo (5.1:1); white on it fails (3.0:1), and orange text on white or grey fails too.
- **Dusty Olive (`secondary`):** the quiet partner. Arches, progress and "done". White text on it passes (5.3:1). Never put it on Space Indigo as text, and never use it for small text on grey.
- **Alabaster Grey (`neutral`):** the wall around the sheets. It is a true neutral on purpose: product photos arrive in every color, and a tinted wall would fight them.
- **White (`surface`):** the sheets people read and type on. Always framed by grey, so it never fills a whole screen.

Helpers: `muted` for supporting text, `line` for the edges of form fields (grey is too faint to mark a field on white), `secondary-soft` and `tertiary-soft` behind status chips, and `error`, a brick red with the warmth of the orange, only for mistakes and refusals.

**Dark mode** keeps the roles: `night` is the wall, Space Indigo is the sheet, and orange does not change. Use `night-muted`, `night-secondary` and `night-error` in place of their light versions.

## Typography

Three typefaces, one job each. All are free on Google Fonts.

- **Bricolage Grotesque: the voice.** Headings, body and buttons. Its uneven, hand-cut shapes grow stronger at large sizes, so keep `font-optical-sizing: auto`. Only two weights, 400 and 800. Fallback: `system-ui, sans-serif`.
- **DM Mono: the facts.** Order codes, times, stock, and amounts in columns, where digits must line up. Fallback: `ui-monospace, monospace`.
- **Instrument Serif italic: the feeling.** One short phrase in the largest heading of a public page, such as "satu tautan". The third face is justified only by this rule. It never appears on seller pages, in buttons, or below 32px. Fallback: `Georgia, serif`.

The tightest spacing belongs to the largest letters. Amounts a buyer must pay use `amount-lg`, because that is the number people check twice. Keep text blocks under 65 characters wide. Write labels in sentence case; Indonesian words are long, and capitals make them slower to read.

## Layout

- **Phone first, at 390px.** Buyers arrive from a chat app. Check each page at 390px and 1280px.
- **The frame:** the page is grey with 12px around it on a phone and 16px on a laptop. Sheets and the window sit inside it.
- **One window per page.** The home page gives it the headline and the PO page gives it the store and title. The dashboard gives it whatever needs attention.
- **Left-aligned.** Headings, text and forms start at the left. Nothing longer than a button label is centered.
- **Uneven on purpose:** in a row of arches, heights differ and all stand on the same floor.
- **Spacing** follows multiples of 4px. Space inside a sheet is 24px; between sheets it is 12 to 16px, so the frame reads as one piece.
- **The next step stays in reach.** On a buyer's phone, the total and the orange button float at the bottom.

## Elevation & Depth

Flat. Depth comes from three layers of color: grey wall, white sheet, navy window. There are no shadows on sheets, cards or buttons.

Only things that truly float over content get a shadow: menus, dialogs and the bottom bar on a phone. It falls straight down and is tinted with the ink: `0 8px 24px rgb(27 37 64 / 0.16)`. In dark mode, use a 1px `line` border instead.

## Shapes

Radius shows rank; it is not one value for everything.

| Shape | Radius | Used for |
|---|---|---|
| Arch | fully round at the top, `rounded.md` at the bottom | Product pictures and store categories only |
| Pill | `rounded.full` | Buttons, quantity buttons, progress bars |
| Window and sheet | `rounded.xl`, or `rounded.lg` on a phone | The largest surfaces |
| Floating menu, product card | `rounded.lg` | Things that sit on a sheet or in the window |
| Form field | `rounded.md` | Softer than a box, squarer than a button, so it reads as "type here" |
| Chip | `rounded.sm` | Status |

An inner corner is always smaller than the corner around it. The order summary is a **ticket**: a white sheet with a round notch on each side where it would tear, and a dashed line between them. Dividers are 1px in `neutral`; form fields have a 1px `line` border.

## Components

- **Primary button:** an orange pill with a separate orange circle holding an arrow. The arrow circle appears only when the button opens another page. Buttons that send a form are a single pill.
- **Secondary button:** a grey pill on a sheet, a white pill in the window. Never outlined in orange.
- **Floating menu:** a white bar inside the window with the logo at the left. On a phone it shows the logo and one action.
- **Product card:** picture in an arch, name, stock in DM Mono, price, then the quantity buttons. Quantity buttons are navy, because choosing an amount is not the next step.
- **Ticket:** items, then the tear, then what to pay now in `amount-lg`, then what is left to pay later.
- **Form field:** a visible label above, never only a placeholder. The error message sits below the field and says how to fix it.
- **Status chip:** always a word, never only a color.
- **Orders table (seller):** codes and amounts in DM Mono, amounts right-aligned, rows at least 52px high.
- **Focus:** a 3px Space Indigo ring with a 2px gap; white in the window and in dark mode.
- **Motion:** 180ms ease-out, only for changes the user causes. Buttons give a little when pressed, pictures lean in, and a number that a tap changed pops once. On the home page, the arches rise once, in 500ms. Nothing loops. With reduced motion on, nothing moves.
- **Example PO (home page):** a working order form beside the seller's recap. Tapping an arch puts that product in the cart, and each feature has a button that shows it in the example. It says that it is an example, and nothing is sent or saved.

### In Bootstrap

The system is a Bootstrap 5 theme in `resources/scss/app.scss`. Use Bootstrap's own classes first; the custom classes are only for what Bootstrap doesn't have.

| Part | Write |
|---|---|
| Primary, secondary and quantity button | `btn btn-primary`, `btn btn-light`, `btn btn-dark btn-round` |
| Primary button that opens a page | `<x-next-link>` |
| Window, sheet, ticket tear, arch | `window` with `data-bs-theme="dark"`, `card` or `sheet`, `ticket-tear`, `arch` |
| Field with label and error | `<x-input>`, `<x-select>`, `<x-textarea>`, `<x-file-input>` |
| Status, message, dialog | `<x-status>`, `<x-notice>`, `<x-modal>` |
| Dark mode | `data-bs-theme` on `<html>`. Use `text-body-secondary` and `btn-light`, never a hex color in a view |

## Do's and Don'ts

- Do keep exactly one orange button on a screen. If two actions compete, the second is grey.
- Do put Space Indigo text on orange. Never white.
- Do keep arches for products and store categories. An arch around an icon, a number or a person is decoration.
- Do make every button and link at least 44px high.
- Do say which amount is due now and which is due later, wherever an amount is shown to a buyer.
- Don't use Instrument Serif more than once on a page, or anywhere on seller pages.
- Don't add a weight between 400 and 800. Use size or space.
- Don't add gradients, glass blur, glows or patterned backgrounds.
- Don't put a sheet inside a sheet. Separate groups with space or a 1px line.
- Don't add a sixth main color. A new status gets a new word on an existing chip.
- Don't use emoji as icons. Use Bootstrap Icons.
