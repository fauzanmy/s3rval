# Agent Instructions — s3rval

s3rval is a standalone PHP application for managing S3-compatible object storage.

## Non-negotiable constraints
- No database; browse objects directly from S3-compatible storage.
- Apache DocumentRoot must be `public/`.
- Keep `.env`, `vendor/`, and application source outside the public web root.
- Commit `.env.example`; never commit `.env`.
- Keep `S3_ENDPOINT` (API endpoint) separate from `S3_PUBLIC_URL` (public object URL base).
- Enforce `S3_PREFIX` for every object operation.
- Uploads are private by default. Never claim ACL changes succeeded without provider confirmation.
- Do not assume ETag is an MD5 checksum.
- Rename means copy, verify destination, then delete source; support multipart copy for large objects.
- Use ListObjectsV2 continuation-token pagination.
- Prefer simple, focused code over unnecessary abstractions.

## Architecture
- Controllers orchestrate HTTP requests.
- Services contain application and S3 operations.
- Core contains Router, Request, Response, and View primitives.
- Views use PHP templates.
- Frontend: Tailwind CSS CLI + vanilla JavaScript bundled with esbuild; no React, Vue, or Vite.
- Node/npm are build-time tools, not production runtime requirements.

## Security and quality
- Escape rendered output and validate user-controlled paths/object keys.
- Protect state-changing requests with CSRF.
- Use secure session cookies and regenerate session IDs after login.
- Add/update tests and documentation when behavior changes.

## Technical Specification

Before implementing or modifying features, read
`TECHNICAL-SPECIFICATION.md`.

This document is the authoritative technical contract
for the project.

Do not contradict, silently change, or omit its requirements.
If an implementation decision conflicts with the specification,
ask for clarification before proceeding.

## Asset build
`npm run build` (or `build:css` / `build:js` separately). Build output is not committed.
