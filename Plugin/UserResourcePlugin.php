<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Plugin;

use Magento\Framework\Model\AbstractModel;
use Magento\User\Model\ResourceModel\User as UserResource;
use Mconnect\AdminAccountAlert\Model\Trigger;

/**
 * Magento\User\Model\ResourceModel\User::delete() overrides AbstractDb::delete() and does not
 * dispatch admin_user_delete_after / _delete_commit_after, so deletes are caught here.
 */
class UserResourcePlugin
{
    /** @var Trigger */
    private $trigger;

    public function __construct(Trigger $trigger)
    {
        $this->trigger = $trigger;
    }

    /**
     * @param UserResource $subject
     * @param bool $result
     * @param AbstractModel $user
     * @return bool
     */
    public function afterDelete(UserResource $subject, $result, AbstractModel $user)
    {
        try {
            if ($result && $user->getId()) {
                $this->trigger->userDeleted((int)$user->getId());
            }
        } catch (\Throwable $e) {
            return $result;
        }
        return $result;
    }
}
