<?php
/**
 * Example Symfony Console command — drives local_completionfix from your backend.
 *
 * Pattern: Scan → Confirm → Apply, with explicit dry-run support.
 *
 * Usage:
 *   php bin/console app:moodle:fix-completions --dry-run
 *   php bin/console app:moodle:fix-completions --type=2 --users=42,1023
 *   php bin/console app:moodle:fix-completions --type=1 --courses=100,142
 *
 * Requires:
 *   - App\Service\MoodleApiClient (see MoodleApiClient.php in this folder)
 *   - The Moodle plugin local_completionfix installed and the WS functions
 *     local_completionfix_scan_inconsistencies and local_completionfix_apply_fixes
 *     exposed on the service used by your token.
 *
 * License: GNU GPL v3 or later (matching the plugin license).
 */

namespace App\Command;

use App\Service\MoodleApiClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:moodle:fix-completions',
    description: 'Detect and repair Moodle course completion inconsistencies via local_completionfix',
)]
class FixCompletionsCommand extends Command
{
    private const CHUNK_SIZE = 100;

    public function __construct(private MoodleApiClient $moodle)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'all | 1 | 2', 'all')
            ->addOption('users', null, InputOption::VALUE_REQUIRED, 'Comma-separated Moodle user IDs')
            ->addOption('courses', null, InputOption::VALUE_REQUIRED, 'Comma-separated Moodle course IDs')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Result limit (default 500)', '500')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulate without writing')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Skip the confirmation prompt')
            ->setHelp(<<<HELP
This command scans Moodle for course completion inconsistencies via the
local_completionfix plugin's web services, then applies (or simulates) the
fixes in batches.

Examples:
  # Dry-run scan + simulate everything
  php bin/console app:moodle:fix-completions --dry-run

  # Apply Type 2 fixes for specific users (with confirmation)
  php bin/console app:moodle:fix-completions --type=2 --users=42,1023

  # Apply Type 1 fixes for specific courses, skip confirmation (e.g. cron)
  php bin/console app:moodle:fix-completions --type=1 --courses=100 --yes
HELP
);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io       = new SymfonyStyle($input, $output);
        $dryRun   = (bool) $input->getOption('dry-run');
        $skipConf = (bool) $input->getOption('yes');

        $io->title('Moodle Completion Fix');

        // 1. Scan
        $io->section('Scanning for inconsistencies');
        try {
            $scan = $this->moodle->call('local_completionfix_scan_inconsistencies', [
                'type'      => (string) ($input->getOption('type') ?? 'all'),
                'userids'   => (string) ($input->getOption('users') ?? ''),
                'courseids' => (string) ($input->getOption('courses') ?? ''),
                'limit'     => (int) $input->getOption('limit'),
            ]);
        } catch (\Throwable $e) {
            $io->error('Scan failed: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $count = (int) ($scan['count'] ?? 0);
        if ($count === 0) {
            $io->success('No inconsistency detected.');
            return Command::SUCCESS;
        }

        $rows = $scan['inconsistencies'];
        $io->text(sprintf('%d inconsistency(ies) detected.', $count));

        // Group by type for a quick overview
        $byType = ['1' => 0, '2' => 0];
        foreach ($rows as $r) {
            $key = (string) ($r['incoherence_type'] ?? '1');
            $byType[$key] = ($byType[$key] ?? 0) + 1;
        }
        $io->table(
            ['Metric', 'Value'],
            [
                ['Type 1 (pass-grade quiz misset)', $byType['1']],
                ['Type 2 (course_completions missing)', $byType['2']],
                ['Users affected', count(array_unique(array_column($rows, 'userid')))],
                ['Courses affected', count(array_unique(array_column($rows, 'courseid')))],
            ],
        );

        // 2. Confirm (skipped on dry-run or with --yes)
        if (!$dryRun && !$skipConf) {
            $confirmed = $io->confirm(sprintf('Apply %d fix(es)? This action is logged.', $count), false);
            if (!$confirmed) {
                $io->warning('Aborted by user.');
                return Command::SUCCESS;
            }
        }

        // 3. Apply (or simulate) in chunks
        $io->section($dryRun ? 'Simulating fixes' : 'Applying fixes');
        $pairkeys = array_column($rows, 'pairkey');
        $totalApplied = 0;
        $totalFailed  = 0;
        $batchIds     = [];

        foreach (array_chunk($pairkeys, self::CHUNK_SIZE) as $chunk) {
            try {
                $apply = $this->moodle->call('local_completionfix_apply_fixes', [
                    'pairkeys' => $chunk,
                    'dryrun'   => $dryRun ? 1 : 0,
                ]);
                $totalApplied += (int) ($apply['applied'] ?? 0);
                $totalFailed  += (int) ($apply['failed']  ?? 0);
                if (!empty($apply['batchid'])) {
                    $batchIds[] = $apply['batchid'];
                }
            } catch (\Throwable $e) {
                $io->warning(sprintf('Chunk of %d pairkey(s) failed: %s', count($chunk), $e->getMessage()));
                $totalFailed += count($chunk);
            }
        }

        // 4. Report
        $io->section('Result');
        $io->table(['Metric', 'Value'], [
            ['Mode',        $dryRun ? 'dry-run' : 'live'],
            ['Total rows',  $count],
            ['Applied',     $totalApplied],
            ['Failed',      $totalFailed],
            ['Batch IDs',   $batchIds === [] ? '—' : implode(', ', $batchIds)],
        ]);

        if ($dryRun) {
            $io->warning('Dry-run only — no changes applied.');
            return Command::SUCCESS;
        }

        if ($totalFailed > 0) {
            $io->warning(sprintf(
                '%d failure(s). Check mdl_local_completionfix_log for details: %s',
                $totalFailed,
                $batchIds === [] ? 'no batch ID' : 'batchid IN (' . implode(',', array_map(static fn($b) => "'$b'", $batchIds)) . ')',
            ));
            return Command::FAILURE;
        }

        $io->success('All fixes applied successfully.');
        return Command::SUCCESS;
    }
}
