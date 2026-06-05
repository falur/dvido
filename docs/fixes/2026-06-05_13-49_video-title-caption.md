---
date: 2026-06-05 13:49
source: text
status: done
---

# Fix: video title caption

## Context
User asked to replace generic Telegram video captions like "Video from YouTube" / "Video from Instagram" with the real video title when it is available. Project `docs/rules.md` and `docs/arch.md` are absent, so the fix follows the existing `DownloadAudioUseCase` metadata pattern.

## What Changed
| # | File | What changed | Why |
|---|------|--------------|-----|
| 1 | `app/src/UseCase/DownloadVideoUseCase.php` | Video downloads now ask `yt-dlp` for `.info.json`, extract a non-empty `title`, cap it to 1024 chars, and use it as `sendVideo` caption. | Send the actual video title in Telegram while preserving the existing platform caption as fallback. |
| 2 | `app/src/UseCase/DownloadVideoUseCase.php` | Download artifact lookup now returns the media file separately from `.info.json`, and cleanup removes both files. | Prevent metadata files from being treated as downloaded media and avoid leaving temporary metadata behind. |
| 3 | `tests/Unit/DownloadVideoUseCaseTest.php` | Added tests for metadata artifact detection, missing/invalid/empty titles, trimming, and caption limit truncation. | Cover the new behavior and fallback paths without hitting external services. |

## Tests and Checks
| Command | Result | Notes |
|---------|--------|-------|
| `php -l app/src/UseCase/DownloadVideoUseCase.php && php -l tests/Unit/DownloadVideoUseCaseTest.php` | OK | No syntax errors. |
| `composer test -- --filter DownloadVideoUseCaseTest` | OK | 8 tests, 19 assertions. PHPUnit reports existing config schema warnings. |
| `composer test` | OK | 16 tests, 38 assertions. PHPUnit reports existing config schema warnings and vendor PHP 8.5 deprecation notices. |
| `composer psalm` | Failed | No remaining errors in `DownloadVideoUseCase`; existing failures remain in `SpiralContainerAdapter`, entity finality rules, and `DownloadAudioUseCase`. |
| `git diff --check` | OK | No whitespace errors. |

## Open Questions
None
