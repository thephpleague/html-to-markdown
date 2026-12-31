# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Verification

### Before reporting a fix or PR as ready

- Get a fresh independent review of the final diff. Passing your own tests is not enough.
- For regex, delimiter or parser changes, time adversarial inputs at doubling sizes (long runs of brackets, backslashes, delimiters and nesting) to catch quadratic behaviour.
- For html-to-markdown escaping changes, check for lost text, indented code and HTML blocks, nested lists, and subclasses of the built-in converters.
- State exactly what was and was not tested, including known gaps in fuzzers or generators.

## Pull requests and commits

### Contributor PRs and commits

- If a maintainer has approved a change to a contributor's PR and the fork allows maintainer edits, push it directly. Do not ask the contributor for permission in the reply.
- Sign all commits, including those on local release branches, and verify signatures before handing a branch over.
- PHPUnit data providers must use the `#[DataProvider]` attribute, not only the annotation.
