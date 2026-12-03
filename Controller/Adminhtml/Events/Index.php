<?php
declare(strict_types=1);

namespace Mconnect\AdminAccountAlert\Controller\Adminhtml\Events;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_AdminAccountAlert::events';

    public function execute(): ResultInterface
    {
        /** @var \Magento\Backend\Model\View\Result\Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu('Mconnect_AdminAccountAlert::events');
        $resultPage->getConfig()->getTitle()->prepend(__('Admin Account Changes'));
        return $resultPage;
    }
}
