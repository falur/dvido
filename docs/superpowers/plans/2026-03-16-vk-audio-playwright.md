# VK Audio Download via Playwright — Implementation Plan

> **For agentic workers:** REQUIRED: Use superpowers:subagent-driven-development (if subagents available) or superpowers:executing-plans to implement this plan. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Download VK audio tracks via a Node.js Playwright script called from PHP, integrating into the existing `DownloadAudioUseCase` flow.

**Architecture:** Node.js CLI script (`tools/vk-audio-dl/index.js`) intercepts VK audio network requests via Playwright headless browser. PHP `VkAudioDownloader` service calls it via `Symfony\Process`. `DownloadAudioUseCase` branches on platform name to choose between yt-dlp and VK downloader.

**Tech Stack:** Node.js 18+, Playwright, PHP 8.5, Symfony Process

**Spec:** `docs/superpowers/specs/2026-03-16-vk-audio-playwright-design.md`

---

## Chunk 1: Node.js CLI Script

### Task 1: Scaffold Node.js project

**Files:**
- Create: `tools/vk-audio-dl/package.json`
- Create: `tools/vk-audio-dl/.gitignore`

- [ ] **Step 1: Create package.json**

```json
{
  "name": "vk-audio-dl",
  "version": "1.0.0",
  "private": true,
  "type": "module",
  "scripts": {
    "start": "node index.js"
  },
  "dependencies": {
    "playwright": "^1.50.0"
  }
}
```

- [ ] **Step 2: Create .gitignore**

```
node_modules/
```

- [ ] **Step 3: Install dependencies**

Run: `cd tools/vk-audio-dl && npm install`
Expected: `node_modules/` created, `package-lock.json` generated

- [ ] **Step 4: Install Playwright Chromium**

Run: `cd tools/vk-audio-dl && npx playwright install chromium`
Expected: Chromium binary downloaded

- [ ] **Step 5: Commit**

```bash
git add tools/vk-audio-dl/package.json tools/vk-audio-dl/package-lock.json tools/vk-audio-dl/.gitignore
git commit -m "feat(vk-audio): scaffold Node.js project with Playwright dependency"
```

---

### Task 2: Implement CLI argument parsing

**Files:**
- Create: `tools/vk-audio-dl/index.js`

- [ ] **Step 1: Write index.js with argument parsing**

```js
import { parseArgs } from 'node:util';
import { resolve } from 'node:path';

const { values } = parseArgs({
  options: {
    url: { type: 'string' },
    output: { type: 'string' },
    'storage-state': { type: 'string' },
    login: { type: 'boolean', default: false },
    email: { type: 'string' },
    password: { type: 'string' },
  },
  strict: true,
});

if (values.login) {
  if (!values.email || !values.password || !values['storage-state']) {
    console.error('Usage: --login --email <email> --password <pass> --storage-state <path>');
    process.exit(1);
  }
  console.log('Login mode — email:', values.email);
  // TODO: implement login flow (Task 3)
  process.exit(0);
}

if (!values.url || !values.output || !values['storage-state']) {
  console.error('Usage: --url <url> --output <path> --storage-state <path>');
  process.exit(1);
}

const url = values.url;
const output = resolve(values.output);
const storageState = resolve(values['storage-state']);

console.log('Download mode — url:', url, 'output:', output);
// TODO: implement download flow (Task 4)
process.exit(0);
```

- [ ] **Step 2: Test argument parsing manually**

Run: `node tools/vk-audio-dl/index.js --url "https://vk.com/audio-123_456" --output "/tmp/test.mp3" --storage-state "runtime/vk-session.json"`
Expected: prints `Download mode — url: https://vk.com/audio-123_456 output: /tmp/test.mp3`

Run: `node tools/vk-audio-dl/index.js`
Expected: prints usage error, exit code 1

Run: `node tools/vk-audio-dl/index.js --login --email "a@b.com" --password "pass" --storage-state "runtime/vk-session.json"`
Expected: prints `Login mode — email: a@b.com`

- [ ] **Step 3: Commit**

```bash
git add tools/vk-audio-dl/index.js
git commit -m "feat(vk-audio): add CLI argument parsing"
```

---

### Task 3: Implement login flow

**Files:**
- Modify: `tools/vk-audio-dl/index.js`

- [ ] **Step 1: Implement login function**

Replace the `// TODO: implement login flow` section. Add the following imports to the **top of the file** (with the other imports), and add the functions before the arg parsing logic:

```js
// Add these to the top-level imports at the top of the file
import { chromium } from 'playwright';
import { createInterface } from 'node:readline';

async function promptStdin(question) {
  const rl = createInterface({ input: process.stdin, output: process.stderr });
  return new Promise((resolve) => {
    rl.question(question, (answer) => {
      rl.close();
      resolve(answer.trim());
    });
  });
}

async function login(email, password, storageStatePath) {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const page = await context.newPage();

  try {
    await page.goto('https://vk.com', { waitUntil: 'domcontentloaded' });

    // Click "Sign in" if on landing page
    const signInButton = page.locator('[data-testid="loginButton"], .VkIdForm__signInButton, a[href*="login"]').first();
    if (await signInButton.isVisible({ timeout: 3000 }).catch(() => false)) {
      await signInButton.click();
    }

    // Fill email
    const emailInput = page.locator('input[name="login"], input[type="email"], input[name="email"]').first();
    await emailInput.waitFor({ timeout: 10000 });
    await emailInput.fill(email);

    // Click continue/submit
    const continueButton = page.locator('button[type="submit"], .vkc__EnterLogin__button, .vkc__Button__title').first();
    await continueButton.click();

    // Fill password
    const passwordInput = page.locator('input[name="password"], input[type="password"]').first();
    await passwordInput.waitFor({ timeout: 10000 });
    await passwordInput.fill(password);

    // Submit password
    const submitButton = page.locator('button[type="submit"], .vkc__EnterPassword__button, .vkc__Button__title').first();
    await submitButton.click();

    // Check for 2FA
    try {
      const codeInput = page.locator('input[name="code"], input[data-testid="otp-input"]').first();
      await codeInput.waitFor({ timeout: 5000 });

      // 2FA required
      const code = await promptStdin('Enter 2FA code: ');
      await codeInput.fill(code);

      const confirmButton = page.locator('button[type="submit"]').first();
      await confirmButton.click();
    } catch {
      // No 2FA prompt — continue
    }

    // Wait for successful login (redirect to feed/main page)
    await page.waitForURL(/vk\.com\/(feed|im|id)/, { timeout: 15000 });

    // Save session
    await context.storageState({ path: storageStatePath });
    console.error('Login successful, session saved to', storageStatePath);
  } finally {
    await browser.close();
  }
}
```

Then replace the login TODO block:

```js
if (values.login) {
  if (!values.email || !values.password || !values['storage-state']) {
    console.error('Usage: --login --email <email> --password <pass> --storage-state <path>');
    process.exit(1);
  }
  try {
    await login(values.email, values.password, resolve(values['storage-state']));
    process.exit(0);
  } catch (err) {
    console.error('Login failed:', err.message);
    process.exit(1);
  }
}
```

- [ ] **Step 2: Test login manually (requires real VK account)**

Run: `node tools/vk-audio-dl/index.js --login --email "your@email.com" --password "yourpass" --storage-state "runtime/vk-session.json"`
Expected: Prompts for 2FA if enabled, then prints "Login successful, session saved to ..."

Verify: `ls -la runtime/vk-session.json`
Expected: File exists with cookies/localStorage data

- [ ] **Step 3: Commit**

```bash
git add tools/vk-audio-dl/index.js
git commit -m "feat(vk-audio): implement headless VK login with 2FA support"
```

---

### Task 4: Implement audio download flow

**Files:**
- Modify: `tools/vk-audio-dl/index.js`

- [ ] **Step 1: Implement download function**

Add `writeFile` import to the **top of the file** (with the other imports), and add the function after the login function:

```js
// Add to top-level imports
import { writeFile } from 'node:fs/promises';

async function downloadAudio(url, outputPath, storageStatePath) {
  let browser;
  try {
    browser = await chromium.launch({ headless: true });
  } catch (err) {
    console.error('Failed to launch browser:', err.message);
    process.exit(1);
  }

  const context = await browser.newContext({ storageState: storageStatePath });
  const page = await context.newPage();

  let audioBuffer = null;
  let audioUrl = null;

  // Intercept audio responses
  page.on('response', async (response) => {
    const responseUrl = response.url();
    const contentType = response.headers()['content-type'] || '';

    // VK audio streams typically have audio/* content type or contain .mp3 in URL
    const isAudio =
      contentType.startsWith('audio/') ||
      (/\.mp3(\?|$)/.test(responseUrl));

    if (isAudio && response.status() === 200) {
      audioUrl = responseUrl;
      try {
        audioBuffer = await response.body();
      } catch {
        // Range request — will download separately
      }
    }
  });

  try {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 15000 });

    // Check if session is valid (not redirected to login)
    if (page.url().includes('login') || page.url().includes('authorize')) {
      console.error('Session expired — please re-login');
      process.exit(2);
    }

    // Click play button
    const playButton = page.locator('.audio_row__play_btn, .AudioRow__playButton, [data-testid="play-button"], .audio_play_wrap').first();
    await playButton.waitFor({ timeout: 10000 });
    await playButton.click();

    // Wait for audio interception
    const startTime = Date.now();
    const timeout = 30000;
    while (!audioUrl && Date.now() - startTime < timeout) {
      await page.waitForTimeout(500);
    }

    if (!audioUrl) {
      throw new Error('Timeout: no audio stream intercepted within 30s');
    }

    // If we didn't capture the body (range request), download the full file
    if (!audioBuffer) {
      const response = await page.request.get(audioUrl);
      audioBuffer = await response.body();
    }

    await writeFile(outputPath, audioBuffer);
    console.error(`Downloaded ${audioBuffer.length} bytes to ${outputPath}`);
  } finally {
    await browser.close();
  }
}
```

- [ ] **Step 2: Wire download function to CLI**

Replace the download TODO block:

```js
if (!values.url || !values.output || !values['storage-state']) {
  console.error('Usage: --url <url> --output <path> --storage-state <path>');
  process.exit(1);
}

try {
  await downloadAudio(values.url, resolve(values.output), resolve(values['storage-state']));
  process.exit(0);
} catch (err) {
  console.error('Download failed:', err.message);
  process.exit(1);
}
```

- [ ] **Step 3: Test download manually (requires valid session)**

First ensure `runtime/vk-session.json` exists from Task 3.

Run: `node tools/vk-audio-dl/index.js --url "https://vk.com/audio-2001234_456789" --output "/tmp/test_audio.mp3" --storage-state "runtime/vk-session.json"`
Expected: File created at `/tmp/test_audio.mp3`, non-zero size, playable as mp3

Run: `node tools/vk-audio-dl/index.js --url "https://vk.com/audio-2001234_456789" --output "/tmp/test.mp3" --storage-state "runtime/nonexistent.json"`
Expected: Error about missing storage state, exit code 1

- [ ] **Step 4: Commit**

```bash
git add tools/vk-audio-dl/index.js
git commit -m "feat(vk-audio): implement audio download via network interception"
```

---

## Chunk 2: PHP Integration

### Task 5: Add VK audio config

**Files:**
- Modify: `app/config/telegram.php`
- Modify: `app/src/Application/Config/TelegramConfig.php`
- Modify: `.env.sample`

- [ ] **Step 1: Add vk_audio platform and config keys to telegram.php**

In `app/config/telegram.php`, add `vk_audio` platform **before** the existing `vk` entry (line 19), and add config keys after `maxFileSize`:

```php
// After line 13 (maxFileSize):
'vkAudioDlPath' => env('VK_AUDIO_DL_PATH', directory('root') . 'tools/vk-audio-dl/index.js'),
'vkSessionPath' => env('VK_SESSION_PATH', directory('runtime') . 'vk-session.json'),
```

```php
// In platforms array, before the 'vk' entry (before line 19):
new Platform(name: 'vk_audio', pattern: '#vk\.com/audio-?\d+_\d+#i', label: 'VK Audio', mediaType: MediaType::Audio),
```

- [ ] **Step 2: Add getters to TelegramConfig**

In `app/src/Application/Config/TelegramConfig.php`, add to the `$config` defaults and add getter methods:

Add to `$config` array:
```php
'vkAudioDlPath' => '',
'vkSessionPath' => '',
```

Add methods:
```php
public function getVkAudioDlPath(): string
{
    return (string) ($this->config['vkAudioDlPath'] ?? '');
}

public function getVkSessionPath(): string
{
    return (string) ($this->config['vkSessionPath'] ?? '');
}
```

- [ ] **Step 3: Add env vars to .env.sample**

Add after the `DOWNLOAD_DIR` line:

```
# VK Audio (Playwright)
VK_AUDIO_DL_PATH=tools/vk-audio-dl/index.js
VK_SESSION_PATH=runtime/vk-session.json
```

- [ ] **Step 4: Verify config loads**

Run: `composer psalm`
Expected: No new errors

- [ ] **Step 5: Commit**

```bash
git add app/config/telegram.php app/src/Application/Config/TelegramConfig.php .env.sample
git commit -m "feat(vk-audio): add vk_audio platform config and env variables"
```

---

### Task 6: Create VkSessionExpiredException

**Files:**
- Create: `app/src/Exception/VkSessionExpiredException.php`

- [ ] **Step 1: Create exception class**

```php
<?php

declare(strict_types=1);

namespace App\Exception;

final class VkSessionExpiredException extends \RuntimeException
{
    public function __construct(string $message = 'VK session expired, admin re-login required')
    {
        parent::__construct($message);
    }
}
```

- [ ] **Step 2: Verify with psalm**

Run: `composer psalm`
Expected: No new errors

- [ ] **Step 3: Commit**

```bash
git add app/src/Exception/VkSessionExpiredException.php
git commit -m "feat(vk-audio): add VkSessionExpiredException"
```

---

### Task 7: Create VkAudioDownloader service

**Files:**
- Create: `app/src/Service/VkAudioDownloader.php`
- Create: `tests/Unit/Service/VkAudioDownloaderTest.php`

- [ ] **Step 1: Write test for VkAudioDownloader**

```php
<?php

declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Application\Config\TelegramConfig;
use App\Exception\VkSessionExpiredException;
use App\Service\VkAudioDownloader;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class VkAudioDownloaderTest extends TestCase
{
    public function testBuildCommand(): void
    {
        $config = $this->createMock(TelegramConfig::class);
        $config->method('getVkAudioDlPath')->willReturn('/app/tools/vk-audio-dl/index.js');
        $config->method('getVkSessionPath')->willReturn('/app/runtime/vk-session.json');

        $downloader = new VkAudioDownloader($config, new NullLogger());

        $reflection = new \ReflectionMethod($downloader, 'buildCommand');
        $command = $reflection->invoke($downloader, 'https://vk.com/audio-123_456', '/tmp/out.mp3');

        $this->assertSame('node', $command[0]);
        $this->assertContains('/app/tools/vk-audio-dl/index.js', $command);
        $this->assertContains('--url', $command);
        $this->assertContains('https://vk.com/audio-123_456', $command);
        $this->assertContains('--output', $command);
        $this->assertContains('/tmp/out.mp3', $command);
        $this->assertContains('--storage-state', $command);
        $this->assertContains('/app/runtime/vk-session.json', $command);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `composer test -- --filter VkAudioDownloaderTest`
Expected: FAIL — class `VkAudioDownloader` not found

- [ ] **Step 3: Implement VkAudioDownloader**

```php
<?php

declare(strict_types=1);

namespace App\Service;

use App\Application\Config\TelegramConfig;
use App\Exception\VkSessionExpiredException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Process;

final readonly class VkAudioDownloader
{
    private const int PROCESS_TIMEOUT = 60;
    private const int EXIT_SESSION_EXPIRED = 2;

    public function __construct(
        private TelegramConfig $config,
        private LoggerInterface $logger,
    ) {}

    public function download(string $url, string $outputPath): void
    {
        $command = $this->buildCommand($url, $outputPath);

        $this->logger->info('Downloading VK audio', ['url' => $url, 'output' => $outputPath]);

        $process = new Process($command);
        $process->setTimeout(self::PROCESS_TIMEOUT);
        $process->run();

        if ($process->getExitCode() === self::EXIT_SESSION_EXPIRED) {
            throw new VkSessionExpiredException();
        }

        if (!$process->isSuccessful()) {
            throw new \RuntimeException('VK audio download failed: ' . $process->getErrorOutput());
        }

        $this->logger->info('VK audio downloaded', ['output' => $outputPath]);
    }

    /**
     * @return list<string>
     */
    private function buildCommand(string $url, string $outputPath): array
    {
        return [
            'node',
            $this->config->getVkAudioDlPath(),
            '--url', $url,
            '--output', $outputPath,
            '--storage-state', $this->config->getVkSessionPath(),
        ];
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `composer test -- --filter VkAudioDownloaderTest`
Expected: PASS

- [ ] **Step 5: Run psalm**

Run: `composer psalm`
Expected: No new errors

- [ ] **Step 6: Commit**

```bash
git add app/src/Service/VkAudioDownloader.php tests/Unit/Service/VkAudioDownloaderTest.php
git commit -m "feat(vk-audio): add VkAudioDownloader service with tests"
```

---

### Task 8: Modify DownloadAudioUseCase for VK platform branching

**Files:**
- Modify: `app/src/UseCase/DownloadAudioUseCase.php`
- Create: `tests/Unit/UseCase/DownloadAudioUseCaseVkBranchTest.php`

- [ ] **Step 1: Write test for VK branch in downloadAudio**

This test verifies that when platform is `vk_audio`, the UseCase calls `VkAudioDownloader` instead of yt-dlp.

```php
<?php

declare(strict_types=1);

namespace Tests\Unit\UseCase;

use App\Application\Config\TelegramConfig;
use App\Entity\Download;
use App\Entity\TelegramUser;
use App\Enum\DownloadStatus;
use App\Enum\MediaType;
use App\Service\DownloadService;
use App\Service\VkAudioDownloader;
use App\UseCase\DownloadAudioUseCase;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SergiX44\Nutgram\Nutgram;
use Spiral\Translator\TranslatorInterface;

final class DownloadAudioUseCaseVkBranchTest extends TestCase
{
    public function testDownloadAudioCallsVkDownloaderForVkPlatform(): void
    {
        $useCase = new DownloadAudioUseCase(
            downloadService: $downloadService = $this->createMock(DownloadService::class),
            bot: $this->createMock(Nutgram::class),
            translator: $this->createMock(TranslatorInterface::class),
            config: $config = $this->createMock(TelegramConfig::class),
            logger: new NullLogger(),
            vkAudioDownloader: $vkDownloader = $this->createMock(VkAudioDownloader::class),
        );

        $config->method('getDownloadDir')->willReturn('/tmp/test-downloads');

        // VkAudioDownloader::download should be called exactly once
        $vkDownloader->expects($this->once())
            ->method('download')
            ->with(
                'https://vk.com/audio-123_456',
                $this->stringContains('audio_'),
            );

        $reflection = new \ReflectionMethod($useCase, 'downloadAudio');
        $result = $reflection->invoke($useCase, 'https://vk.com/audio-123_456', 'vk_audio');

        // Should return [filePath, null] (no info.json for VK)
        $this->assertStringContainsString('audio_', $result[0]);
        $this->assertStringEndsWith('.mp3', $result[0]);
        $this->assertNull($result[1]);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `composer test -- --filter DownloadAudioUseCaseVkBranchTest`
Expected: FAIL — constructor signature mismatch (missing `vkAudioDownloader` parameter)

- [ ] **Step 3: Modify DownloadAudioUseCase**

In `app/src/UseCase/DownloadAudioUseCase.php`:

**Add imports** at the top:
```php
use App\Exception\VkSessionExpiredException;
use App\Service\VkAudioDownloader;
```

**Add constructor parameter:**
```php
public function __construct(
    private DownloadService $downloadService,
    private Nutgram $bot,
    private TranslatorInterface $translator,
    private TelegramConfig $config,
    private LoggerInterface $logger,
    private VkAudioDownloader $vkAudioDownloader,
) {}
```

**Modify `execute()`** — change the `downloadAudio` call (line 35) to pass platform:
```php
[$filePath, $infoJsonPath] = $this->downloadAudio($download->url, $download->platform);
```

**Add VkSessionExpiredException catch** before the existing `catch (\Throwable $e)` block:
```php
} catch (VkSessionExpiredException $e) {
    $this->logger->warning('VK session expired, admin re-login required', ['url' => $download->url]);

    $this->downloadService->markFailed($download, 'VK session expired');

    $this->bot->sendMessage(
        text: $this->translator->trans('download_failed'),
        chat_id: $download->telegramUser->telegramId,
    );
} catch (\Throwable $e) {
```

**Modify `downloadAudio()` — change signature and add VK branch at the top of the method body.**

Change method signature from:
```php
private function downloadAudio(string $url): array
```
to:
```php
private function downloadAudio(string $url, string $platform): array
```

Then insert the VK branch **after** the `mkdir` block (after line 118) and **before** `$outputTemplate = ...` (line 120):
```php
    if ($platform === 'vk_audio') {
        $outputPath = $downloadDir . '/' . \uniqid('audio_', true) . '.mp3';
        $this->vkAudioDownloader->download($url, $outputPath);

        return [$outputPath, null];
    }
```

The rest of the method (yt-dlp logic from line 120 onwards) stays exactly as-is.

- [ ] **Step 4: Run test to verify it passes**

Run: `composer test -- --filter DownloadAudioUseCaseVkBranchTest`
Expected: PASS

- [ ] **Step 5: Run all tests**

Run: `composer test`
Expected: All tests pass

- [ ] **Step 6: Run psalm**

Run: `composer psalm`
Expected: No new errors

- [ ] **Step 7: Run cs:fix**

Run: `composer cs:fix`
Expected: Code formatted

- [ ] **Step 8: Commit**

```bash
git add app/src/UseCase/DownloadAudioUseCase.php tests/Unit/UseCase/DownloadAudioUseCaseVkBranchTest.php
git commit -m "feat(vk-audio): integrate VkAudioDownloader into DownloadAudioUseCase"
```

---

### Task 9: Verify platform detection for VK audio URLs

**Files:**
- Create: `tests/Unit/UseCase/ResolveMediaPlatformVkAudioTest.php`

- [ ] **Step 1: Write test for VK audio URL matching**

```php
<?php

declare(strict_types=1);

namespace Tests\Unit\UseCase;

use App\Application\Config\Platform;
use App\Application\Config\TelegramConfig;
use App\Enum\MediaType;
use App\UseCase\ResolveMediaPlatformUseCase;
use PHPUnit\Framework\TestCase;

final class ResolveMediaPlatformVkAudioTest extends TestCase
{
    private ResolveMediaPlatformUseCase $useCase;

    protected function setUp(): void
    {
        $config = $this->createMock(TelegramConfig::class);
        $config->method('getPlatforms')->willReturn([
            new Platform(name: 'vk_audio', pattern: '#vk\.com/audio-?\d+_\d+#i', label: 'VK Audio', mediaType: MediaType::Audio),
            new Platform(name: 'vk', pattern: '#vk\.com/video#i', label: 'VK Video', mediaType: null),
        ]);

        $this->useCase = new ResolveMediaPlatformUseCase($config);
    }

    public function testMatchesVkAudioUrl(): void
    {
        $result = $this->useCase->execute('https://vk.com/audio-2001234_456789');
        $this->assertNotNull($result);
        $this->assertSame('vk_audio', $result->name);
        $this->assertSame(MediaType::Audio, $result->mediaType);
    }

    public function testMatchesVkAudioUrlWithoutDash(): void
    {
        $result = $this->useCase->execute('https://vk.com/audio2001234_456789');
        $this->assertNotNull($result);
        $this->assertSame('vk_audio', $result->name);
    }

    public function testDoesNotMatchVkAudiosLibrary(): void
    {
        $result = $this->useCase->execute('https://vk.com/audios12345');
        $this->assertNull($result);
    }

    public function testDoesNotMatchVkVideo(): void
    {
        $result = $this->useCase->execute('https://vk.com/video-123_456');
        $this->assertNotNull($result);
        $this->assertSame('vk', $result->name);
    }
}
```

- [ ] **Step 2: Run tests**

Run: `composer test -- --filter ResolveMediaPlatformVkAudioTest`
Expected: All 4 tests PASS

- [ ] **Step 3: Commit**

```bash
git add tests/Unit/UseCase/ResolveMediaPlatformVkAudioTest.php
git commit -m "test(vk-audio): add platform detection tests for VK audio URLs"
```

---

### Task 10: Final verification and cleanup

- [ ] **Step 1: Run full test suite**

Run: `composer test`
Expected: All tests pass

- [ ] **Step 2: Run static analysis**

Run: `composer psalm`
Expected: No new errors

- [ ] **Step 3: Run code style**

Run: `composer cs:fix`
Expected: Clean or auto-fixed

- [ ] **Step 4: Verify .gitignore covers runtime session file**

Run: `cat .gitignore | grep runtime`
Expected: `/runtime/` is listed (already present)

- [ ] **Step 5: Final commit if any changes from cs:fix**

```bash
git add -u
git commit -m "chore(vk-audio): code style fixes"
```
