<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mconnect\AdminAccountAlert\Model\Trigger;

/**
 * admin_user_save_commit_after, payload ['object' => Magento\User\Model\User]
 * (Magento\Framework\Model\AbstractModel::afterCommitCallback(), _eventObject 'object').
 */
class UserSaved implements ObserverInterface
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
            $user = $observer->getEvent()->getData('object');
            if (!$user instanceof DataObject || !$user->getId()) {
                return;
            }
            // Magento\User\Observer\Backend\AuthObserver re-saves the user with a newer hash
            // format at login and sets force_new_password. Same password, new hash: not reported.
            $this->trigger->userSaved((int)$user->getId(), (bool)$user->getData('force_new_password'));
        } catch (\Throwable $e) {
            return;
        }
    }
}
