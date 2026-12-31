# SECURITY POLICY

## Supported Versions

Security fixes are not backported to older **minor** versions. They are either released as a patch to the latest minor version branch, or included in a new minor version.

When a new **major** version is released (`5.0`, `6.0`, etc), the previous one (`4.x`) will receive bug fixes for *at least* 3 months and security updates for 6 months after that new release comes out.

(This policy may change without warning in the future and exceptions may be made on a case-by-case basis.)

## Reporting a Vulnerability

If you discover a security vulnerability within this package, please report it using any of the following methods:

- [Open a private security advisory on GitHub](https://github.com/thephpleague/html-to-markdown/security/advisories/new) (preferred)
- Email Colin O'Dell at <colinodell@gmail.com>

Problems which only happen with Markdown parsers that don't follow the [CommonMark spec](https://spec.commonmark.org/) will likely be considered bugs in those parsers, so reports about them will usually be rejected here. We may still make exceptions, such as for serious problems which affect many parsers.

All security vulnerabilities will be promptly addressed. Please do not disclose security-related issues publicly until a fix has been announced.
