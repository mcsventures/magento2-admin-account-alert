<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Plugin;

use Magento\Authorization\Model\ResourceModel\Rules as RulesResource;
use Magento\Authorization\Model\Rules;
use Mconnect\AdminAccountAlert\Model\Trigger;

/**
 * Rules::saveRel() rewrites authorization_rule with plain SQL and fires no event.
 * Used by the user role form and by integration permissions.
 */
class RulesResourcePlugin
{
    /** @var Trigger */
    private $trigger;

    public function __construct(Trigger $trigger)
    {
        $this->trigger = $trigger;
    }

    /**
     * @param RulesResource $subject
     * @param mixed $result
     * @param Rules $rule
     * @return mixed
     */
    public function afterSaveRel(RulesResource $subject, $result, Rules $rule)
    {
        try {
            $this->trigger->rulesSaved((int)$rule->getRoleId());
        } catch (\Throwable $e) {
            return $result;
        }
        return $result;
    }
}
