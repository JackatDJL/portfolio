# Private application PDF workflow

This extends application management from PR #32. It reuses `CvProfileContentResolver`, `CvViewModel`, the CV LaTeX template and `CvPdfRenderer`. `CvPdfRenderer::compile` renders both letters and CVs. There is no second CV renderer or browser-to-PDF service.

## Control Panel

Save edits before using the PDF actions:

- **Vollständige PDF prüfen** creates a fresh private inline preview. It bypasses the canonical cache and deletes its result after sending.
- **PDF exportieren** downloads the canonical composite. Every request resolves current dependencies before checking the content fingerprint.
- **Empfängerzugriff erstellen** issues a named independent grant. Copy the URL immediately; its raw token is shown once and never stored. It grants access to the complete private PDF, including future saved changes. Preview the saved application before sharing it.
- The grant list shows labels and timestamps without secrets. Revoke one grant or explicitly revoke all grants. Existing recipient sessions are checked against the current grant state on every request. Already downloaded copies cannot be recalled.

Only super users may use CP generation and link-management actions. The existing CV-only download remains available. No action sends email.

A full export requires recipient organisation/address, subject, salutation, non-empty body, closing and configured sender name/address. Drafts can still be saved without these export requirements. Sender identity comes from the site globals and private contacts from the encrypted CV globals. A malformed configured private field stops the export; it never becomes a public placeholder. Unconfigured optional contacts are omitted, except that `ApplicationLetter::make()` uses the CV's public email when its private email is empty. Review the preview to confirm which address will appear before sharing. CV profiles/templates are resolved on a detached overlay and never saved.

## German letter and composition

The Anschreiben follows the supplied reference's first-page layout: A4 with 25 mm margins, Noto Sans SemiCondensed at 11 pt, a plain right-aligned 10 pt sender block, a recipient block near 57 mm, and a right-aligned German date line with the sender's city. A bold subject supports authored line breaks, followed by the salutation, compact paragraphs, closing and optional typed name or handwritten graphic. Text is black and email/URL links are blue. There is no decorative rule, repeated return-address line, page number or automatically appended Anlagen block.

The letter fonts are bundled under `resources/application-fonts` with their OFL license and source attribution. They are separate from the existing CV fonts, and their bytes participate in the application export fingerprint. The export reuses the existing CV template, renderer and resolved profile. When enabled, the private handwritten signature adds a dated signature strip to that application CV without changing stored profile content.

The letter uses two LuaLaTeX passes to position its overlay. Longer letters continue on A4 with normal margins, keeping closing/signature together. A selected private handwritten signature is materialized only in the private export work directory, then reused in the letter and after the final content of the application CV. The CV signature strip uses the saved application date or manual override. No signature image or personal content is imported from the reference. The same existing CV renderer and profile resolver render the application CV. Bard supports paragraphs, bold/italic, hard breaks, lists and HTTP(S), mailto and tel links. Authors can use `#cv` and `#document-1`, `#document-2`, etc. in their own letter text; composite part bookmarks also remain available. User text is escaped, and unsupported blocks and unsafe URLs fail validation.

Standalone CV PDFs can include the same encrypted handwritten source only when `private_cv_signature_enabled` is enabled and the request has an active, profile-scoped CV session. Public PDFs remain unsigned. The optional public web motif is generated from allowlisted pattern, color and density settings without reading the signature source. It is an ordinary SVG decoration, not physical UV printing, a passport security feature, anti-copy protection or QES. A CV signature remains visibly copyable after authorized delivery. The authorized CV page fetches the image through the scoped private endpoint only after token exchange; it displays the configured print date/place and typed name alongside the image.

Order is always letter, freshly resolved private CV, then effective supporting documents in author-defined order. Inherit mode uses global defaults; an explicit empty override stays empty. Files must resolve inside the private application-document disk. Missing, encrypted, malformed or oversized documents stop the complete export. Defaults limit attachments to 20 MiB each, 100 MiB total and 300 composite pages.

The pinned `pypdf` helper composes existing PDFs without rasterizing pages. It imports annotations/outlines, groups form fields per input and adds a bookmark per part. Internal named destinations are remapped to output page references, including identical names in different attachments. Letter attachment links target the correct part starts. External URI actions remain intact; accidental surrounding whitespace is removed. The shared URL escaping encodes additional fragment hashes so hyperref does not truncate Matrix room URLs. Supporting documents keep their original page sizes/rotation; generated letter/CV pages are A4. See the [pypdf merging documentation](https://pypdf.readthedocs.io/en/stable/user/merging-pdfs.html).

Remote-file actions still require the external file. Existing cryptographic signatures cannot remain valid after composition. Unresolved internal destinations cause a failure rather than a silently dropped link. No QES is applied.

## Recipient access

`/applications/{UUID}` is a generic access page without sender, recipient or application details. Generated recipient links use this route, remove `#application=TOKEN` before posting it to `/applications/token-exchange`, then open the current PDF at `/applications/{UUID}/pdf`. The exchange checks origin and is rate-limited. Query-string tokens are rejected. Earlier one-segment `/cv/{slug}#application=…` links are accepted as a compatibility path and redirected to the PDF route.

The application recipient database stores only SHA-256 hashes of random 64-character secrets; grant labels are encrypted. Each recipient grant has its own UUID and creation, expiry, last-access and revocation timestamps. New grants never replace existing ones. The CV manager separately stores hashed CV capability tokens and encrypted labels, displays metadata without bearer secrets, and can revoke an individual labeled grant. Application PDF previews issue a temporary token for the connected published CV profile; repeated previews reuse that grant while it remains valid, then revoke and replace it after expiry. Canonical exports reuse or create a permanent CV grant labeled `Bewerbungs Lebenslauf für {application-id}` and put the token only in PDF link fragments. Named grant lookup and creation are serialized with an atomic cache lock before the token is embedded in a PDF. The viewer removes that fragment before exchanging it for a session-scoped capability. CV grants do not authorize applications; application grants do not authorize CV pages. Authorized application rendering explicitly includes private CV data in the PDF itself. Unpublished profiles receive no CV capability link.

The Control Panel shows up to 100 recent events per recipient link: a successful token exchange, a successful PDF response, and public HTML page paths loaded while that grant remains active in the same browser session. The event table stores no IP address or user-agent. A PDF response confirms a request for the file, not that a downloaded copy was later opened; browsing in a separate browser session cannot be attributed to the link.

Responses have private/no-store, no-referrer and noindex headers, with same-origin framing. Statamic static caching excludes `/applications*`; the Content API remains disabled. Range requests still pass authorization.

## Cache and failure behavior

Canonical PDFs live under `storage/app/private/application-pdf-cache`, with 0600 files and 0700 directories. URLs contain no filesystem/cache paths. The fingerprint includes application groups, current resolved CV/profile/template/public entries and private contacts, rendered letter/reusable texts, immutable photo and ordered document byte hashes, code/template/font fingerprints, LuaLaTeX/composition versions and the post-processor version. Filenames use an HMAC keyed by `APP_KEY`. A checksum detects damaged cached PDFs.

A bounded per-application lock serializes publication. Complete, validated output is atomically renamed into place. Keep the work/cache paths on the same filesystem. Private job directories hold attachment/photo snapshots matching the fingerprint. Failures return a redacted 503 with the stage and a random error reference. For LuaLaTeX failures, the matching application log record also includes an allowlisted diagnostic category, numeric source line (when available) and 1-based compiler pass. Categories include `undefined_control_sequence`, `missing_file`, `font_error`, `image_error`, `runaway_argument`, `latex_error`, `tex_error` and `compiler_error`. These values help distinguish template/content errors from missing runtime resources without recording TeX source, private log lines, paths, compiler output or exception messages. Use the reference to locate the corresponding application log record; share only the reference, stage and three compiler diagnostic fields when asking for help. No compiler/parser logs, private document text, partial PDF or stale fallback is sent or logged. Missing export data returns an actionable 422 in the CP and a generic unavailable response for recipients. Intermediate sources/manifests/PDFs are cleaned in `finally` blocks. Composition has page/input/memory limits. The pipeline shares a 90-second generation/lock budget across letter/CV compilation and composition, below the existing web timeout.

Standalone application CVs are cached in a `cv/` subdirectory for at most 15 minutes, the lifetime of the temporary CV grant they embed. The cache key covers that grant, so a rotated or revoked grant always triggers a new compilation. Each request still passes authorization and receives its own disposable copy.

Old versions are pruned after 30 days when a new version is generated. Administrators should also remove abandoned private work directories after a crashed process and include caches in their secure retention policy. Never expose or copy cache/work directories into public storage or SSG output. Cache reuse never extends recipient authorization.

`ApplicationPdfPostProcessor` runs after composition and before final validation/cache publication. The default does nothing. Future implementations must version behavior/configuration changes, operate only on the private file and throw on failure. After the hook the pipeline only validates/checksums and moves the file. This is an extension point for later work, not QES support.

## Runtime and validation

Docker installs the Python environment and German TeX support. Existing installations need the matching dependencies, `APPLICATION_PDF_PYTHON` set to that Python executable, and `php artisan migrate` for `application_access_tokens`, `application_recipient_grants` and `application_recipient_events`. The grants migration preserves existing token hashes and grant state. CP actions never migrate or deploy.

```sh
uv venv /tmp/portfolio-pdf-venv
uv pip install --python /tmp/portfolio-pdf-venv/bin/python -r requirements-pdf.txt
APPLICATION_PDF_PYTHON=/tmp/portfolio-pdf-venv/bin/python STATAMIC_PRO_ENABLED=true php artisan test --compact
```

While iterating, run `composer test:fast`: it skips the `pdf` group, whose tests compile real documents with LuaLaTeX. Run `composer test:pdf` once before pushing PDF, CV or application changes; `composer test` still runs everything. Avoid parallel runs in one checkout, because some tests write to `resources/users/roles.yaml` and shared storage.

Keep the existing LuaLaTeX packages/fonts and add German Babel/hyphenation, such as `texlive-lang-german`. Poppler is needed for tests/evidence, not production composition.

Integration tests use synthetic private data and real LuaLaTeX/pypdf output. They cover address coordinates/page bounds, A4 pagination, part order, duplicate named destinations/external URLs, private contacts, permissions/CSRF/scope/expiry/revocation, cache invalidation/integrity/concurrency and redacted failures/post-processing.

Generate signature evidence in a dedicated directory outside the checkout. It uses only synthetic contact details and a generated test signature; it does not resolve or embed the site's CV entries:

```sh
pdf_evidence_dir=$(mktemp -d /tmp/portfolio-signature-evidence.XXXXXX)
php scripts/render-private-signature-evidence.php "$pdf_evidence_dir"
```

The script creates synthetic CV and cover-letter PDFs, renders their pages, and checks A4 page size, embedded synthetic signature, date/location and typed name. GitHub Actions uploads only these synthetic PDF/page artifacts for 14 days. No rendered evidence belongs in Git.

Electronic signing is a separate explicit operation on the final composite. See [private signature workflow and validation limits](application-signatures.md) and [official provider research](application-signature-provider-research.md). Rendering never initiates signing.

The application CV uses the normal CV template with the application's detached content overlay, without the generic “Lebenslauf zur Bewerbung” heading. Its interactive URL and internal detail-page return context point to the session-authorized application CV route. Supporting documents and external signature processing remain after the final letter/CV composition.
