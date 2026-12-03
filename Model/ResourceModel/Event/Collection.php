<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model\ResourceModel\Event;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Mconnect\AdminAccountAlert\Model\Event;
use Mconnect\AdminAccountAlert\Model\ResourceModel\Event as EventResource;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'event_id';

    protected function _construct()
    {
        $this->_init(Event::class, EventResource::class);
    }
}
