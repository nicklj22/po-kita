# PO-Kita project notes

Short notes that let a new teammate start working without reading the whole project first.
Read this page, then open **only** the note your task needs.

| Your task | Read |
|---|---|
| Any code change | [map.md](map.md): where things are, and the rules that must not break |
| Why something is the way it is, or "should we add X?" | [decisions.md](decisions.md) |
| Anything people see | [design.md](design.md) |
| What to do next | [backlog.md](backlog.md) |

## In five lines

- PO-Kita lets Indonesian jastip and pre-order sellers open a **batch** (one PO), share one link, and collect orders and payments.
- **Buyers have no account.** They come back through a signed link to their order.
- Sellers log in; admins verify stores, suspend sellers, and read reports.
- Laravel 13, Livewire 4, Bootstrap 5, MySQL. Tests use Pest on in-memory SQLite.
- It is a web-programming course project, so a clear demo matters as much as correct code.

## Working rules

- Never edit `main` directly. One change is one branch, made from `main`, so it can be kept or dropped by itself.
- Check before you commit: `composer test` (Pest, Pint and PHPStan). All three must pass.
- Commit messages are lowercase and past tense: "added a login history for the admin".
- Every change in behaviour gets a test that fails without it.

## Keeping this useful

- Update a note in the same branch as the change that makes it wrong.
- Write down **why**, not what: the code already says what.
- Keep each note under about 80 lines. Delete what is no longer true.
- No passwords, keys, or personal data: this repository is public.
