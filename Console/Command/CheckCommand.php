<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Console\Command;

use Magento\Framework\Console\Cli;
use Mconnect\AdminAccountAlert\Model\ActorContext;
use Mconnect\AdminAccountAlert\Model\ChangeFormatter;
use Mconnect\AdminAccountAlert\Model\Config;
use Mconnect\AdminAccountAlert\Model\Scanner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento mconnect:admin-account:check [--baseline]
 */
class CheckCommand extends Command
{
    private const OPTION_BASELINE = 'baseline';

    /** @var Scanner */
    private $scanner;

    /** @var Config */
    private $config;

    /** @var ChangeFormatter */
    private $formatter;

    public function __construct(Scanner $scanner, Config $config, ChangeFormatter $formatter, ?string $name = null)
    {
        $this->scanner = $scanner;
        $this->config = $config;
        $this->formatter = $formatter;
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('mconnect:admin-account:check')
            ->setDescription('Compare admin users, user roles and integrations with the last known state and record changes.')
            ->addOption(
                self::OPTION_BASELINE,
                null,
                InputOption::VALUE_NONE,
                'Accept the current state as the new baseline (the accepted differences are listed in one change entry)'
            );
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->config->isEnabled()) {
            $output->writeln('<error>Admin Account Alert is disabled (mconnect_admin_account_alert/general/enabled).</error>');
            return Cli::RETURN_FAILURE;
        }

        if ($input->getOption(self::OPTION_BASELINE)) {
            $count = $this->scanner->acceptBaseline([
                'source' => ActorContext::SOURCE_CLI,
                'actor' => 'bin/magento mconnect:admin-account:check --baseline',
                'ip' => '',
            ]);
            $output->writeln(sprintf('<info>Baseline reset. %d differences accepted.</info>', $count));
            return Cli::RETURN_SUCCESS;
        }

        $result = $this->scanner->scan(null, 30);
        if (!$result['ran']) {
            $output->writeln('<comment>Another check is running. Try again in a minute.</comment>');
            return Cli::RETURN_SUCCESS;
        }
        if ($result['baseline']) {
            $output->writeln('<info>No snapshot yet. Baseline stored, nothing to compare.</info>');
            return Cli::RETURN_SUCCESS;
        }
        if (!$result['events']) {
            $output->writeln('<info>No changes since the last check.</info>');
            return Cli::RETURN_SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Type', 'Account', 'Action', 'Changes', 'Full access']);
        foreach ($result['events'] as $event) {
            $table->addRow([
                $this->formatter->typeLabel((string)$event['entity_type']),
                (string)$event['entity_label'],
                (string)$event['action'],
                wordwrap((string)$event['changes'], 70, "\n", true),
                $event['full_access'] ? 'YES' : '',
            ]);
        }
        $table->render();
        $output->writeln(sprintf(
            '%d changes recorded. They are emailed with the next cron run when email alerts are on.',
            count($result['events'])
        ));
        return Cli::RETURN_SUCCESS;
    }
}
