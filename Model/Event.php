<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Model;

use Magento\Framework\Model\AbstractModel;

class Event extends AbstractModel
{
    protected function _construct()
    {
        $this->_init(ResourceModel\Event::class);
    }
}
