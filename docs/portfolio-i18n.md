# Portfolio translations

German remains the source language. Existing German URLs and Statamic content files are the source of truth. Activate target languages under **Globals → Sprachen**. The language catalog uses the ICU data installed with PHP, and the control panel bundle includes Flag Icons for German, English and Japanese. Other catalog languages use the neutral icon.

## Editing and publishing

Open a target language from the arrow in Bard or from **Übersetzungen** on a supported short text or grid. Save the German source first so the translation editor can read the current revision. Bard assigns IDs to text blocks as they are edited. Existing content continues to render as before. Translations preserve the source document structure, including link targets, inline marks, assets and code. Bard sets expose only named editorial text fields.

The sparkle action reads a single explicitly allowed field from the server. It creates a draft only when the target field is empty. Draft saves check the previous revision, and publication checks that every translatable field has text for the current source. Source changes make a published version unavailable until its translation is updated and approved again.

A translation draft uses a private file under `storage/app/private/translations`. An approved snapshot uses `content/translations/{reference}.{language}.json`. Its reference is the Statamic entry ID or global handle, and its fields contain approved text, source fingerprints and section identities. Only approved text enters the existing Portfolio Content Sync. Keep the private storage mount in backups to preserve drafts across restores. Content Sync checks imported translation snapshots before integrating them and rebuilds the Stache after importing remote editorial changes. The frontend skips malformed snapshots.

## Provider configuration

Set `OPENROUTER_API_KEY` in the server's secret configuration and list permitted model IDs in `OPENROUTER_TRANSLATION_MODELS`, separated by commas. Select one model under **Globals → AI**. The provider requests zero data retention and denies provider data collection. On installations without credentials the author can continue manual translation. The automated test fakes every provider response.

## CV and rollback

A new profile saves its selected output language, falling back to the selected template's language and then German. Legacy profiles resolve as German. The HTML and PDF use the same content resolver. Japanese PDF rendering requires LuaLaTeX, LuaTeX-ja and Harano Aji Gothic, included in the Docker image.

Deploying requires no data migration. Existing knowledge context values may remain in source YAML. The editor and renderers use the knowledge label and preserve the separate soft-skills context field. Roll back by restoring the previous application revision and its frontend build. Preserve the private storage and approved snapshot files for a later upgrade.

## Cache behavior

| Response | Policy |
| --- | --- |
| Anonymous localized project, blog and publication HTML without cookies, authorization or query parameters | Public revalidation with an ETag scoped to the URL and rendered body |
| Localized entry HTML with credentials, query parameters, preview context or debugging enabled | Private, no-store |
| CV HTML/PDF, including localized, tokenized and personalized responses | Private, no-store. Only anonymous PDF compilation artifacts can be reused by the renderer |
| Statically versioned assets | Existing Nginx cache policy |
| Sitemap | Revalidate on request |

Publication, withdrawal and an imported Git content change flush Statamic's static cache. A changed source fingerprint invalidates its localized route immediately. Language and access state are never inferred from browser language preferences.
