# Design

**Idea:** "Gagang + Jendela". The arch of the logo's bag handle holds the products, and one navy window per page holds what matters most. [DESIGN.md](../../DESIGN.md) has every value and the reasons.

| Part | Rule |
|---|---|
| Library | Bootstrap 5. The theme is `resources/scss/app.scss`; run `npm run build` after a change |
| Views | Bootstrap classes first, then the components in `resources/views/components`. Never write hex colours in a view |
| Orange | `btn-primary`, with **navy** text. White on orange fails contrast |
| One orange button | The next step on a page is orange. Other buttons are `btn-light` |
| Fonts | Bricolage Grotesque for text, DM Mono for codes and amounts, Instrument Serif for one phrase on a public page |
| Window | `window` with `data-bs-theme="dark"`. Once per page |
| Arch | Products and store categories only |
| Touch | Buttons and links at least 44 px high (`link-tap` for links). In a `form-check` the whole row takes the tap, so give it no padding of its own. Most buyers are on a phone |
| Error text | `invalid-feedback` or `text-danger-emphasis`. Plain `text-danger` is too dark to read in dark mode |
| Dark mode | `data-bs-theme` on `<html>`, set by `partials/head` |
| Icons | Bootstrap Icons (`bi bi-…`). No emoji |

Two traps:

- `d-flex` and other display classes are `!important`, so they beat Alpine's `x-show`. Put `x-show` on a wrapper.
- `btn-group` and `input-group` round their first and last child. Keep `@csrf` and hidden inputs outside them.

Check each page at 390 px and 1280 px wide, in light and dark.

## Pictures that would help

- A real photo for the T-shirts: square, at least 800 × 800 px. The demo ones are drawings; the other products have photos.
- The logo without its navy box, as SVG, for the white menu bar, and a 1200 × 630 px picture for link previews.
