<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mconnect\AdminAccountAlert\Model\StateReader;
use Mconnect\AdminAccountAlert\Model\Trigger;

/**
 * admin_user_save_commit_after, payload ['object' => Magento\User\Model\User]
 * (Magento\Framework\Model\AbstractModel::afterCommitCallback(), _eventObject 'object').
 */
class UserSaved implements ObserverInterface
{
    /** @var Trigger */
    private $trigger;

    /** @var EncryptorInterface */
    private $encryptor;

    public function __construct(Trigger $trigger, EncryptorInterface $encryptor)
    {
        $this->trigger = $trigger;
        $this->encryptor = $encryptor;
    }

    public function execute(Observer $observer)
    {
        try {
            $user = $observer->getEvent()->getData('object');
            if (!$user instanceof DataObject || !$user->getId()) {
                return;
            }
            $this->trigger->userSaved((int)$user->getId(), $this->getUpgradedFrom($user));
        } catch (\Throwable $e) {
            return;
        }
    }

    /**
     * Magento\User\Observer\Backend\AuthObserver re-saves the user with a newer hash format at
     * login and sets force_new_password. Same password, new hash: not reported.
     *
     * The user form can send force_new_password too, so the flag alone is not enough: a form save
     * has current_password, and an upgrade starts from a hash in an old format.
     *
     * @param DataObject $user
     * @return string fingerprint of the hash that was upgraded, '' when it was no upgrade
     */
    private function getUpgradedFrom(DataObject $user): string
    {
        $oldHash = (string)$user->getOrigData('password');
        if (!$user->getData('force_new_password') || $user->hasData('current_password') || $oldHash === ''
            || $this->encryptor->validateHashVersion($oldHash, true)
        ) {
            return '';
        }
        return StateReader::passwordFingerprint($oldHash);
    }
}
