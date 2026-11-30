# Contributing

Thanks for helping! Issues and pull requests are welcome in English or Russian.

## Development environment

You only need Docker; PHP and Composer run in a container.

```bash
make install   # build the image and install dependencies
make check     # code style, Rector, PHPStan (max level) and tests: the same as CI
make test      # tests only
make cs-fix    # fix code style
```

Without `make`, run the commands from the `Makefile` with `docker run` directly.

## Rules

- **Tests first.** Write a failing test, then the code. Reference values for checksums must come from official
  sources (Bank of Russia, FNS); put the source in a comment next to the test data.
- **Tests do not use the network.** Real Bank of Russia data lives in `tests/Fixtures/`; the live directory is checked
  by the `Network` suite (`composer test:network`), which CI runs weekly.
- **Architecture.** `src/Requisites` and `src/Banking` are framework-agnostic (`Domain` → `Application` →
  `Infrastructure`); `src/Laravel` and `src/Symfony` are thin bridges that depend only on the core.
  The boundaries are enforced by PHPStan (phpat).
- **Code style.** PER-CS, `declare(strict_types=1)`, `final` classes, readonly value objects, no nested `if`.
- **Commits** follow [Conventional Commits](https://www.conventionalcommits.org/): `feat(banking): ...`, `fix(requisites): ...`.
- Add a line to the `Unreleased` section of `CHANGELOG.md` for user-visible changes.
