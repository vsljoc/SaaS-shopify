# Assistant knowledge: upload, review and publish

Implemented 2026-12-23. Open **AI assistants → Manage knowledge** for an assistant.

## Customer flow

1. Upload UTF-8 TXT/Markdown/OKF or a text-based PDF, or paste text and FAQs. Choose a title and audience. Editor-only is the default.
2. Inspect the extracted text. Compare it with the published version, correct mistakes, and explicitly approve the exact version.
3. Return to the assistant knowledge page and publish. All current sources must be approved; a stale page cannot publish a newer unseen draft.
4. Update by editing the text or uploading a replacement file. Each save creates a new version that requires review again. The current release remains active until the next publication.
5. Preview the published release, search it, and optionally filter to public visitor-safe knowledge. Download the eligible release as an OKF ZIP bundle.

The chatbot answering and embed runtime are subsequent phases. Publishing here activates a reviewed knowledge release for that future runtime; it does not publish a public chatbot endpoint or send documents to an LLM. Ingestion uses no AI credits.

## Permissions and publication

Knowledge management and previews require workspace owner/admin membership or verified super-admin access through the authenticated routes. Staff cannot read private knowledge through these screens. Every source/version is resolved through the authorized assistant; accepting a source ID alone is insufficient.

Source versions are immutable after extraction except for approval state and deletion. Approval records the reviewer/time. Editing creates a new draft and clears approval. Imported OKF verification claims do not count as local review.

Publication stores an immutable manifest of exact version IDs and atomically switches the assistant's active release pointer. Workspace and assistant row locks serialize uploads, quota checks, approval, deletion and publication. Revision checks prevent stale saves and publishes. Repeating a publish at the same revision returns the existing release.

Making a source editor-only immediately blocks its old public versions. Changing it back to public does not restore public visibility until a newly approved release is published. Public reads require both the source's current permission and the published version's public audience. Deletion tombstones the source and erases all its stored originals, text, filenames and metadata; historical manifests cannot restore it. Already downloaded exports cannot be recalled, and database backups follow the deployment's backup-retention policy.

To restore older text, copy it from version history into a new draft, then review and publish. This preserves a review trail instead of silently switching the live release.

## Formats, limits and extraction

- Maximum original upload: 2 MB. Maximum normalized body: 250,000 UTF-8 bytes. PDFs: at most 100 pages. Image/scanned PDFs need OCR and are not supported; protected PDFs are rejected rather than unlocked.
- TXT/Markdown is processed locally after upload. PDFs use a queue job and a separate PHP process with a 15-second timeout, 128 MB memory limit, and 16 MB per-stream decompression cap. The child does not bootstrap Laravel or load the application environment file. These are resource bounds, not a claim of complete OS-level isolation; production workers should run with restricted network/filesystem privileges.
- PDF extraction uses `smalot/pdfparser` 2.15.0. YAML is a direct runtime dependency pinned to compatible patched Symfony releases (`^7.4.27`). No unrelated framework upgrade was performed.
- Frontmatter must be a mapping, at most 16 KB, without duplicate keys, custom object tags, or anchors/aliases. Nesting/JSON conversion is bounded. This is a restricted source-import subset, not a complete OKF bundle importer.
- Text and imported metadata remain data: instructions, HTML, links, and file paths are not executed. Previews escape HTML. External URLs are not fetched. ZIP imports, URL crawling, OCR and Office documents are not part of this upload release.
- Pending ingestion reserves original base64 storage plus the maximum normalized body/metadata allowance. Completion adjusts to actual retained payload bytes; failure keeps only the original's charge. Every retained version counts toward `ai.knowledge_bytes`; source slots use `ai.sources`. Removing a source releases its payload storage and slot. Database/index overhead is not counted as payload storage.
- Published previews show at most 50 matches, with search applied across the whole authorized release. Export reads in chunks and has a 50 MB source-payload cap. Source history is paginated.

Plan downgrades, inactive assistants, and exhausted source/storage allowances block serving published knowledge through the preview/export service. Owners can still read their drafts and remove sources to recover space. Configure nonzero source/storage allowances in the customer's plan before use; this feature does not silently grant allowances to existing subscriptions.

## OKF output

Exports target [OKF v0.3](https://github.com/open-knowledge-format/open-knowledge-format/blob/main/SPEC.md). The bundle contains a root `index.md` and `concepts/<stable-source-uuid>.md`. Each concept includes type/title, current generation/review information, lifecycle status, and `x-studio-*` source/version/audience metadata. Unknown imported metadata is preserved except application-managed trust/lifecycle fields. No imported verification is promoted to local approval. Original uploaded files are not included in the export.

This implementation creates knowledge sources and manifests without vectors or model-assisted summarization. The published-query service filters workspace, assistant, active release, source revocation and audience before exposing any text. Future chatbot retrieval must use this permission boundary.

## Deployment and recovery

```text
composer install
php artisan migrate
npm run build
php artisan view:cache
```

Run the ordinary Laravel queue worker and scheduler. `ai:extract-knowledge` runs every minute, processes up to ten pending versions, and marks extraction older than five minutes as interrupted while releasing unused reserved storage. A source's **Process now** button can handle a pending PDF when no worker is available. Failed/interrupted uploads can be replaced with a new document or pasted text.

Knowledge tables use the central connection. Original bytes are base64-encoded in the private database; there are no public storage URLs or user-controlled filesystem paths. Deploy with the database's normal access controls, backup encryption and deletion policy.

## Validation

```text
php -d extension=pdo_sqlite vendor/bin/phpunit tests/Feature/AiKnowledgeTest.php tests/Feature/AiPlatformTest.php
php -d extension=pdo_sqlite vendor/bin/phpunit --testsuite Unit
```

Coverage includes review gates, stale updates/publication, release replay, cross-workspace/staff access, quotas, failed ingestion, real PDF extraction, imported trust reset, HTML escaping, OKF export, deletion and public/private transitions. Tests use isolated databases and make no external AI calls. Browser/device visual testing and PostgreSQL concurrency/load drills remain deployment checks.

Composer audit still reports advisories in existing dependencies outside the PDF/YAML changes. The newly added PDF parser and updated YAML parser have no reported advisories in the audit performed for this work. Review the remaining dependency backlog before claiming overall production readiness.
