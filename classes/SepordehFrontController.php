<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

abstract class SepordehFrontController extends ModuleFrontController
{
    public $ssl = true;

    protected function sepordehCheckoutUrl()
    {
        return $this->context->link->getPageLink('order', true, null, 'step=3');
    }

    protected function sepordehFail($message, $fault = '')
    {
        // پیام سرور ممکن است آرایه یا آبجکت باشد
        if (!is_string($message)) {
            $message = json_encode($message, JSON_UNESCAPED_UNICODE);
        }
        PrestaShopLogger::addLog('Sepordeh: ' . str_replace(array('<', '>', '{', '}'), '', $message), 2, null, 'Cart', (int) Tools::getValue('id_cart'), true);
        Hook::exec('actionSepordehFailed', array('message' => $message, 'fault' => $fault));

        $notice = str_replace(
            array('{fault}', '{transaction_id}'),
            array($message, ''),
            (string) $this->module->sepordehText('SEPORDEH_FAILED')
        );

        // اگر متن تنظیم‌شده {fault} نداشته باشد، دلیل خطا در انتهای آن اضافه می‌شود
        if (strpos((string) $this->module->sepordehText('SEPORDEH_FAILED'), '{fault}') === false) {
            $notice .= ' (' . $message . ')';
        }

        if ($this->module->sepordehIsModern()) {
            $this->errors[] = htmlspecialchars($notice, ENT_QUOTES, 'UTF-8');
            $this->redirectWithNotifications($this->sepordehCheckoutUrl());
        }
        // PrestaShop 1.6
        $this->context->smarty->assign(array('sepordeh_message' => $notice, 'sepordeh_checkout' => $this->sepordehCheckoutUrl(), 'sepordeh_back' => $this->module->sepordehT('بازگشت به تسویه‌حساب')));
        $this->setTemplate('failed.tpl');
    }
}
