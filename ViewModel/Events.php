<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Mconnect\AdminAccountAlert\Model\ActorContext;
use Mconnect\AdminAccountAlert\Model\ChangeFormatter;
use Mconnect\AdminAccountAlert\Model\Config;
use Mconnect\AdminAccountAlert\Model\ResourceModel\Event\Collection;
use Mconnect\AdminAccountAlert\Model\ResourceModel\Event\CollectionFactory;
use Mconnect\AdminAccountAlert\Model\StateReader;

class Events implements ArgumentInterface
{
    public const PAGE_SIZE = 50;

    /** @var CollectionFactory */
    private $collectionFactory;

    /** @var RequestInterface */
    private $request;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var Config */
    private $config;

    /** @var ChangeFormatter */
    private $formatter;

    /** @var Collection|null */
    private $collection;

    public function __construct(
        CollectionFactory $collectionFactory,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        TimezoneInterface $timezone,
        Config $config,
        ChangeFormatter $formatter
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->timezone = $timezone;
        $this->config = $config;
        $this->formatter = $formatter;
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    public function isScanEnabled(): bool
    {
        return $this->config->isScanEnabled();
    }

    public function isEmailEnabled(): bool
    {
        return $this->config->isEmailEnabled();
    }

    /**
     * @return array<string, string>
     */
    public function getTypeOptions(): array
    {
        return [
            '' => 'All',
            StateReader::TYPE_USER => 'Admin users',
            StateReader::TYPE_ROLE => 'User roles',
            StateReader::TYPE_INTEGRATION => 'Integrations',
            'baseline' => 'Baseline resets',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getSourceOptions(): array
    {
        return [
            '' => 'All',
            ActorContext::SOURCE_ADMIN => 'Admin panel',
            ActorContext::SOURCE_API => 'API',
            ActorContext::SOURCE_CLI => 'Command line or script',
            ActorContext::SOURCE_CRON => 'Cron',
            ActorContext::SOURCE_SCAN => 'Scheduled check',
        ];
    }

    public function getTypeFilter(): string
    {
        $value = (string)$this->request->getParam('type', '');
        return array_key_exists($value, $this->getTypeOptions()) ? $value : '';
    }

    public function getSourceFilter(): string
    {
        $value = (string)$this->request->getParam('source', '');
        return array_key_exists($value, $this->getSourceOptions()) ? $value : '';
    }

    public function getCurrentPage(): int
    {
        $page = (int)$this->request->getParam('p', 1);
        $last = $this->getLastPage();
        if ($page < 1) {
            return 1;
        }
        return $page > $last ? $last : $page;
    }

    public function getTotal(): int
    {
        return (int)$this->getBaseCollection()->getSize();
    }

    public function getLastPage(): int
    {
        return max(1, (int)ceil($this->getTotal() / self::PAGE_SIZE));
    }

    public function getRows(): Collection
    {
        $collection = $this->getBaseCollection();
        $collection->setPageSize(self::PAGE_SIZE);
        $collection->setCurPage($this->getCurrentPage());
        return $collection;
    }

    public function getPageUrl(int $page, ?string $type = null, ?string $source = null): string
    {
        $params = ['p' => $page];
        $type = $type === null ? $this->getTypeFilter() : $type;
        $source = $source === null ? $this->getSourceFilter() : $source;
        if ($type !== '') {
            $params['type'] = $type;
        }
        if ($source !== '') {
            $params['source'] = $source;
        }
        return $this->urlBuilder->getUrl('mconnect_accountalert/events/index', ['_query' => $params]);
    }

    public function getCheckUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_accountalert/events/check');
    }

    public function getBaselineUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_accountalert/events/baseline');
    }

    public function getConfigUrl(): string
    {
        return $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'mconnect_admin_account_alert']);
    }

    public function typeLabel(string $type): string
    {
        return $this->formatter->typeLabel($type);
    }

    public function sourceLabel(string $source): string
    {
        $options = $this->getSourceOptions();
        return $options[$source] ?? $source;
    }

    public function sourceHint(string $source): string
    {
        return ActorContext::sourceLabel($source);
    }

    public function formatDate(?string $createdAtUtc): string
    {
        if (!$createdAtUtc) {
            return '';
        }
        try {
            return (string)$this->timezone->formatDateTime(
                new \DateTime($createdAtUtc, new \DateTimeZone('UTC')),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::MEDIUM
            );
        } catch (\Throwable $e) {
            return $createdAtUtc . ' UTC';
        }
    }

    private function getBaseCollection(): Collection
    {
        if ($this->collection === null) {
            $collection = $this->collectionFactory->create();
            $type = $this->getTypeFilter();
            if ($type !== '') {
                $collection->addFieldToFilter('entity_type', $type);
            }
            $source = $this->getSourceFilter();
            if ($source !== '') {
                $collection->addFieldToFilter('source', $source);
            }
            $collection->setOrder('event_id', Collection::SORT_ORDER_DESC);
            $this->collection = $collection;
        }
        return $this->collection;
    }
}
