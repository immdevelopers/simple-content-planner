# My Drive

My Drive is the shared handoff space for final social media assets. Every brand automatically has a virtual root folder, following the existing brand name and logo. No separate folder creation or synchronization is required when a brand is created or renamed.

With team workflow enabled, Super Admin and Uploader can browse My Drive. Uploader sees handed-off packages, including published packages and legacy packages already marked ready. Cam-Edit prepares and previews assigned material through Upload Konten. A workflow handoff releases its active package and creates the publication assignment in one transaction. The shared-access table below describes the legacy mode.

The **Upload Konten** dashboard tab sits before **My Drive**. Cam-Edit / Super Admin create and prepare packages in Upload Konten; empty drafts remain there. My Drive lists packages after at least one file has been uploaded. Uploaded Draft packages are visible for preview, while Uploader downloads still require ready status. Marking a package ready opens its My Drive reading view; returning it to Draft opens its preparation view.

Opening a result in My Drive shows images or a video player in place, with thumbnail navigation, caption copy, publish date/time, and destination platforms alongside it. Preparing files, editing caption, slide ordering, and ready-state controls stay in Upload Konten. All active account roles can view both tabs; write/download permissions remain enforced by the server.

Suggested structure: **Brand → month / campaign folder → content package**. Folders can be nested up to eight levels; names must be unique within the same parent. Only empty folders can be deleted. A package can be moved to another folder within its brand through Edit Paket. Planner links and folders cannot cross brands.

## Roles and handoff

| Action | Super Admin | Copywriter | Cam-Edit | Uploader |
| --- | --- | --- | --- | --- |
| Browse all folders, packages, captions; play / preview supported files | Yes | Yes | Yes | Yes |
| Copy captions | Yes | Yes | Yes | Yes |
| Create / rename folders; create / edit packages; upload and order files | Yes | No | Yes | No |
| Set Draft / Siap publish | Yes | No | Yes | No |
| Download Draft files / ZIP | Yes | No | Yes | No |
| Download ready files / ZIP | Yes | No | Yes | Yes |
| Delete ready packages | Yes | No | Return to Draft first | No |

Uploader is an additional account role available in Pengaturan. It does not grant planner editing, job completion, brand management, or account management. Existing users retain their roles. All routes require an active authenticated user; read/download/write permissions are enforced on the server, including direct URLs. Preview access naturally allows a viewer to save previewed media through their browser; this is not DRM.

## Package contents

- Choose **Brand → planner month → content**. The server derives the title, format, publish date/time and destination platforms from that content plan. These fields are shown as a read-only summary; users do not enter them again.
- Enter the final caption, rendered as text and copied without HTML conversion. There is no package-level publishing-instructions field.
- Main assets with numbered order, per-slide label, and instructions; separate supporting attachments.
- One thumbnail / cover image. Replacing it deletes the old thumbnail only after the new file and metadata have committed.

The month selector includes months with planner content; the content list is fetched for the selected brand and month without the old 300-record limit. Switching brand changes the destination Drive folder and clears the previous content selection. Caption text stays in the form. Loading/error states disable saving until a valid selection is available, with a retry control for failed requests.

Planner edits synchronize title, format, date/time and platforms into linked packages. Caption and original files remain in Drive. A format change returns the package to Draft for Cam-Edit to review its assets. Deleting a planner leaves the package, files and last synchronized metadata intact. Legacy packages without a planner link are preserved and can be linked through Edit Paket; existing links are backfilled by the synchronization migration. Existing packages stay in their brand when edited, and optional custom-folder selection remains available.

Packages start as **Draft**. Cam-Edit marks them **Siap publish** after checking the material. Ready packages require at least one main file and a caption (except Other). Video requires a video asset plus thumbnail; carousel requires at least two images; Single requires main images. Story accepts images, videos, or both, with at least one main asset. Every referenced file must exist. Ready packages are locked against changes until Cam-Edit / Admin returns them to Draft. This is a file handoff; no automatic posting to social platforms occurs.

## Files and storage

Original uploaded bytes are preserved. The private local `drive` disk stores UUID objects under `storage/app/drive/uploads/{brand}/{package}/`; it is never linked into public storage. Back up this directory **and** the database together. Existing public / R2 planner media storage is unchanged. A production instance must use durable shared storage when running multiple application servers.

Defaults in `config/drive.php`: **512 MB per file, 2 GB and 50 files per package**. Thumbnail limits: JPG / PNG / WebP, 10 MB, 8000 px per dimension. PHP `fileinfo`, `gd`, `zip`, and writable private storage are required. The local startup script sets `upload_max_filesize=512M`, `post_max_size=600M`, and `max_execution_time=600`. Browser uploads send files larger than 4 MB as sequential 4 MB parts, avoiding whole-video request limits at a proxy. Allow at least 5 MB request bodies (including multipart metadata) on every HTTP hop for this browser flow; whole-file API requests still need the full configured limit. Original bytes are streamed back together on private storage, then checked with the same thumbnail, package, permission and ready-state rules as ordinary uploads.

Small files require a JSON HTTP 201 acknowledgement and have a ten-minute client timeout. Large-file parts have a two-minute timeout per request, HTTP 200 progress acknowledgements, and HTTP 201 only after final assembly and database commit. Retry reuses the same upload token and resumes from the server's last confirmed part. A unique database receipt prevents duplicate files if the final response is lost. Login redirects, expired access and network failure never count as success. A stopped batch keeps failed and unattempted selections; confirmed successes are excluded. File-group metadata is frozen per batch and mutation controls stay locked until completion. Planner headlines and linked package titles share a 255-character limit.

Temporary parts live in the private `storage/app/drive/chunk-uploads/{user}/{UUID}/` tree, isolated by user and package. At most three unfinished uploads per user are retained. Parts expire after 24 hours and are pruned when that user next uploads or when `php artisan media:cleanup` runs; include that existing command in the hosting maintenance cron. Completed parts are removed immediately. Shared filesystem locks protect concurrent chunk requests and cleanup. Reserve roughly twice a large file's size plus 100 MB for assembly and final storage, in addition to existing assets and ZIP exports.

Images (JPEG, PNG, WebP, GIF, AVIF), video (MP4, WebM, MOV, M4V), common audio, PDF and text have preview routes. Playback still depends on browser codec support; use original downloads for unsupported codecs. Active markup such as HTML / SVG is served as inert plain text with `nosniff`. Other file formats can be stored and downloaded. Authenticated video/audio streaming supports HTTP byte ranges.

Single-file downloads keep the original filename. ZIP downloads contain original assets in numbered `konten/`, `thumbnail/`, `pendukung/` directories, plus `caption.txt` and an automatically generated `urutan-file.txt` with ordered file labels and slide notes. Archive names are sanitized and unique. ZIP creation uses disk, not a full archive in PHP memory. Allow free disk space at least equal to the package size plus 100 MB. Exports are deleted after successful send; stale exports older than 24 hours are removed before the next archive generation.

File removal uses the durable `media_deletions` queue with a storage-disk field: queue inside the metadata transaction, delete after commit, retry failures with `php artisan media:cleanup`. Brand deletion includes its nested Drive files and packages. Failed uploads roll back metadata and clean newly written UUID files without deleting existing package files.

## Verification

`php artisan test --filter='MyDriveTest|DrivePlannerSyncTest'` covers role enforcement, shared folders, hierarchy, cross-brand/month restrictions, server-derived metadata, subsequent planner synchronization, private original files, limits, rollback, thumbnail replacement, ready-state locking, slide order, range streaming, safe text preview, ZIP integrity, search, cascades and cleanup. `php scripts/check-local.php` additionally checks file references, ZIP support, storage, SQLite integrity and existing planner media.
