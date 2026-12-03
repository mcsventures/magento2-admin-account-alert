<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Controller\Adminhtml\Events;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Mconnect\AdminAccountAlert\Model\Config;
use Mconnect\AdminAccountAlert\Model\Scanner;

/**
 * "Run Check Now": same comparison as the cron job.
 */
class Check extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_AdminAccountAlert::events';

    /** @var Scanner */
    private $scanner;

    /** @var Config */
    private $config;

    /** @var FormKeyValidator */
    private $formKeyValidator;

    public function __construct(Context $context, Scanner $scanner, Config $config, FormKeyValidator $formKeyValidator)
    {
        parent::__construct($context);
        $this->scanner = $scanner;
        $this->config = $config;
        $this->formKeyValidator = $formKeyValidator;
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/index');
        if (!$this->formKeyValidator->validate($this->getRequest())) {
            $this->messageManager->addErrorMessage(__('Invalid form key. Reload the page and try again.'));
            return $redirect;
        }
        if (!$this->config->isEnabled()) {
            $this->messageManager->addErrorMessage(__('Admin Account Alert is disabled.'));
            return $redirect;
        }
        try {
            $result = $this->scanner->scan(null, 10);
            if (!$result['ran']) {
                $this->messageManager->addNoticeMessage(__('Another check is running. Try again in a minute.'));
            } elseif ($result['baseline']) {
                $this->messageManager->addSuccessMessage(__('No snapshot existed. The current accounts were stored as the baseline.'));
            } elseif ($result['events']) {
                $this->messageManager->addWarningMessage(__('%1 changes found and added to the list below.', count($result['events'])));
            } else {
                $this->messageManager->addSuccessMessage(__('No changes since the last check.'));
            }
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('The check failed: %1', $e->getMessage()));
        }
        return $redirect;
    }
}
