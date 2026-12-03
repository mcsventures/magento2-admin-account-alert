<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Controller\Adminhtml\Events;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Mconnect\AdminAccountAlert\Model\ActorContext;
use Mconnect\AdminAccountAlert\Model\Config;
use Mconnect\AdminAccountAlert\Model\Scanner;

/**
 * "Accept Current State as Baseline". Needs the confirm checkbox and a valid form key.
 */
class Baseline extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_AdminAccountAlert::events';

    /** @var Scanner */
    private $scanner;

    /** @var Config */
    private $config;

    /** @var ActorContext */
    private $actorContext;

    /** @var FormKeyValidator */
    private $formKeyValidator;

    public function __construct(
        Context $context,
        Scanner $scanner,
        Config $config,
        ActorContext $actorContext,
        FormKeyValidator $formKeyValidator
    ) {
        parent::__construct($context);
        $this->scanner = $scanner;
        $this->config = $config;
        $this->actorContext = $actorContext;
        $this->formKeyValidator = $formKeyValidator;
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/index');
        if (!$this->formKeyValidator->validate($this->getRequest())) {
            $this->messageManager->addErrorMessage(__('Invalid form key. Reload the page and try again.'));
            return $redirect;
        }
        if ((string)$this->getRequest()->getParam('confirm') !== '1') {
            $this->messageManager->addErrorMessage(__('Tick the confirmation box first. Nothing was changed.'));
            return $redirect;
        }
        if (!$this->config->isEnabled()) {
            $this->messageManager->addErrorMessage(__('Admin Account Alert is disabled.'));
            return $redirect;
        }
        try {
            $count = $this->scanner->acceptBaseline($this->actorContext->resolve());
            $this->messageManager->addSuccessMessage(
                __('Baseline reset. %1 differences were accepted and listed in one entry below.', $count)
            );
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('The baseline was not changed: %1', $e->getMessage()));
        }
        return $redirect;
    }
}
