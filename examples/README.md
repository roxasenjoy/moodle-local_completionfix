# Symfony integration examples

Drop these two files into your Symfony project to drive the plugin from your backend.

## Setup (4 steps)

```bash
# 1. Copy the files
cp MoodleApiClient.php       /your/symfony/src/Service/
cp FixCompletionsCommand.php /your/symfony/src/Command/
```

```yaml
# 2. Register the service in config/services.yaml
services:
  App\Service\MoodleApiClient:
    arguments:
      $moodleUrl:   '%env(MOODLE_URL)%'
      $moodleToken: '%env(MOODLE_TOKEN)%'
```

```dotenv
# 3. Configure .env.local
MOODLE_URL=https://your-moodle.tld
MOODLE_TOKEN=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

```bash
# 4. Run
php bin/console app:moodle:fix-completions --dry-run
php bin/console app:moodle:fix-completions --type=2 --users=42,1023
php bin/console app:moodle:fix-completions --type=1 --courses=100 --yes
```

## What's in here

| File | Drop into | Purpose |
|---|---|---|
| `MoodleApiClient.php` | `src/Service/` | Minimal Moodle WS HTTP client (curl, zero dep) |
| `FixCompletionsCommand.php` | `src/Command/` | Symfony command: `Scan → Confirm → Apply` with chunking, dry-run, filters |

Both files are licensed GNU GPL v3 or later, like the plugin itself.
