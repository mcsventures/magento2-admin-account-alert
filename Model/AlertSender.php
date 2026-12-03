<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\Escaper;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\Store;
use Mconnect\AdminAccountAlert\Model\ResourceModel\Event as EventResource;
use Psr\Log\LoggerInterface;

/**
 * Sends one email with every change that has not been emailed yet (last 24 hours, max 200 rows).
 */
class AlertSender
{
    public const TEMPLATE_ID = 'mconnect_admin_account_alert_changes';
    private const MAX_ROWS = 200;
    private const MAX_AGE_SECONDS = 86400;

    /** @var TransportBuilder */
    private $transportBuilder;

    /** @var Config */
    private $config;

    /** @var EventResource */
    private $events;

    /** @var ChangeFormatter */
    private $formatter;

    /** @var Escaper */
    private $escaper;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        TransportBuilder $transportBuilder,
        Config $config,
        EventResource $events,
        ChangeFormatter $formatter,
        Escaper $escaper,
        TimezoneInterface $timezone,
        LoggerInterface $logger
    ) {
        $this->transportBuilder = $transportBuilder;
        $this->config = $config;
        $this->events = $events;
        $this->formatter = $formatter;
        $this->escaper = $escaper;
        $this->timezone = $timezone;
        $this->logger = $logger;
    }

    /**
     * @return int number of changes emailed
     */
    public function sendPending(): int
    {
        $rows = $this->events->getPending(gmdate('Y-m-d H:i:s', time() - self::MAX_AGE_SECONDS), self::MAX_ROWS);
        if (!$rows) {
            return 0;
        }
        $recipients = $this->config->getRecipients();
        if (!$recipients) {
            $this->logger->warning('No alert recipient configured and no General Contact email set');
            return 0;
        }

        $fullAccess = [];
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int)$row['event_id'];
            if ((int)$row['full_access'] === 1) {
                $fullAccess[] = (string)$row['entity_label'];
            }
        }

        try {
            $this->transportBuilder
                ->setTemplateIdentifier(self::TEMPLATE_ID)
                ->setTemplateOptions([
                    'area' => FrontNameResolver::AREA_CODE,
                    'store' => Store::DEFAULT_STORE_ID,
                ])
                ->setTemplateVars([
                    'count' => (string)count($rows),
                    'store_url' => $this->config->getBaseUrl(),
                    'full_access' => $fullAccess
                        ? 'Full admin access was given to: ' . implode(', ', array_unique($fullAccess))
                        : '',
                    'rows' => $this->renderRows($rows),
                ])
                ->setFromByScope($this->config->getSenderIdentity(), Store::DEFAULT_STORE_ID);
            foreach ($recipients as $email) {
                $this->transportBuilder->addTo($email);
            }
            $this->transportBuilder->getTransport()->sendMessage();
        } catch (\Throwable $e) {
            $this->logger->error('Alert email failed: ' . $e->getMessage());
            return 0;
        }

        $this->events->markEmailed($ids);
        $this->logger->info('Alert email sent', ['changes' => count($ids), 'to' => implode(',', $recipients)]);
        return count($ids);
    }

    /**
     * Every value is escaped here; the template prints the result with |raw.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function renderRows(array $rows): string
    {
        $cell = 'style="border:1px solid #ccc;padding:6px;vertical-align:top;text-align:left"';
        $html = '<table cellspacing="0" cellpadding="0" style="border-collapse:collapse;width:100%">'
            . '<tr>'
            . '<th ' . $cell . '>Time</th>'
            . '<th ' . $cell . '>Change</th>'
            . '<th ' . $cell . '>Details</th>'
            . '<th ' . $cell . '>By</th>'
            . '<th ' . $cell . '>IP</th>'
            . '</tr>';
        foreach ($rows as $row) {
            $change = $this->formatter->typeLabel((string)$row['entity_type']) . ' "' . $row['entity_label'] . '" '
                . (string)$row['action'];
            $by = ActorContext::sourceLabel((string)$row['source']);
            if ((string)$row['actor'] !== '') {
                $by .= ': ' . $row['actor'];
            }
            $details = nl2br((string)$this->escaper->escapeHtml((string)$row['changes']));
            if ((int)$row['full_access'] === 1) {
                $details = '<strong style="color:#b00">FULL ACCESS</strong><br>' . $details;
            }
            $html .= '<tr>'
                . '<td ' . $cell . '>' . $this->escaper->escapeHtml($this->formatTime((string)$row['created_at'])) . '</td>'
                . '<td ' . $cell . '>' . $this->escaper->escapeHtml($change) . '</td>'
                . '<td ' . $cell . '>' . $details . '</td>'
                . '<td ' . $cell . '>' . $this->escaper->escapeHtml($by) . '</td>'
                . '<td ' . $cell . '>' . $this->escaper->escapeHtml((string)$row['ip']) . '</td>'
                . '</tr>';
        }
        return $html . '</table>';
    }

    private function formatTime(string $utc): string
    {
        try {
            $date = new \DateTime($utc, new \DateTimeZone('UTC'));
            $zone = (string)$this->timezone->getConfigTimezone();
            if ($zone !== '') {
                $date->setTimezone(new \DateTimeZone($zone));
            }
            return $date->format('Y-m-d H:i:s T');
        } catch (\Throwable $e) {
            return $utc . ' UTC';
        }
    }
}
