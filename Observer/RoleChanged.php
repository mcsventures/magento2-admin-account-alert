<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mconnect\AdminAccountAlert\Model\Trigger;

/**
 * authorization_roles_save_commit_after and authorization_roles_delete_commit_after,
 * payload ['object' => Magento\Authorization\Model\Role].
 */
class RoleChanged implements ObserverInterface
{
    /** @var Trigger */
    private $trigger;

    public function __construct(Trigger $trigger)
    {
        $this->trigger = $trigger;
    }

    public function execute(Observer $observer)
    {
        try {
            $role = $observer->getEvent()->getData('object');
            if (!$role instanceof DataObject || !$role->getId()) {
                return;
            }
            $this->trigger->roleChanged([
                'role_id' => (int)$role->getId(),
                'role_type' => (string)$role->getData('role_type'),
                'user_id' => (int)$role->getData('user_id'),
                'user_type' => (string)$role->getData('user_type'),
            ]);
        } catch (\Throwable $e) {
            return;
        }
    }
}
