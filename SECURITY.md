# Security policy

## Supported versions

Security fixes are released for the latest minor version.

## Data sent outside your application

- `vendor/bin/rekvizit update` (and `DirectoryUpdater::update()`) downloads the BIC directory from cbr.ru;
  nothing is sent.
- The self-employed check sends the INN and the date to the FNS service (statusnpd.nalog.ru), and only when
  you call it. In a PSR-16 cache the INN is pseudonymised, not encrypted: the key is an HMAC of the INN and
  the date with your application secret, and the INN in the stored text is replaced by a placeholder. Whether
  the person is self-employed is still stored, so protect the cache like other personal data. Exception messages
  show the INN masked.

Nothing else leaves your application: validation and the directory work offline.

## Reporting a vulnerability

Please do not open a public issue. Report it privately through
[GitHub Security Advisories](https://github.com/Voyanara/rekvizit/security/advisories/new).
You will get an answer within a few days; once a fix is released, the advisory is published with credit to you.
