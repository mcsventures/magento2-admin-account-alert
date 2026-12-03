<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Plugin;

use Magento\Framework\Model\AbstractModel;
use Magento\Integration\Model\ResourceModel\Integration as IntegrationResource;
use Mconnect\AdminAccountAlert\Model\Trigger;

/**
 * Magento\Integration\Model\Integration has no own event prefix, so saves and deletes are
 * caught on its resource model (inherited AbstractDb::save() and delete()).
 */
class IntegrationResourcePlugin
{
    /** @var Trigger */
    private $trigger;

    public function __construct(Trigger $trigger)
    {
        $this->trigger = $trigger;
    }

    /**
     * @param IntegrationResource $subject
     * @param mixed $result
     * @param AbstractModel $object
     * @return mixed
     */
    public function afterSave(IntegrationResource $subject, $result, AbstractModel $object)
    {
        $this->notify($object);
        return $result;
    }

    /**
     * @param IntegrationResource $subject
     * @param mixed $result
     * @param AbstractModel $object
     * @return mixed
     */
    public function afterDelete(IntegrationResource $subject, $result, AbstractModel $object)
    {
        $this->notify($object);
        return $result;
    }

    private function notify(AbstractModel $object): void
    {
        try {
            if ($object->getId()) {
                $this->trigger->integrationChanged((int)$object->getId());
            }
        } catch (\Throwable $e) {
            return;
        }
    }
}
