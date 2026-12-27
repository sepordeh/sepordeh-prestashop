<?php
require_once _PS_MODULE_DIR_ . 'sepordeh/classes/SepordehFrontController.php';

class SepordehCallbackModuleFrontController extends SepordehFrontController
{
    public function postProcess()
    {
        $idCart = (int) Tools::getValue('id_cart');
        $key = (string) Tools::getValue('sp_key');
        if (!$idCart || !hash_equals($this->module->sepordehCallbackToken($idCart), $key)) {
            return $this->sepordehFail($this->module->sepordehT('سفارش معتبر نیست .'));
        }

        // قفل برای جلوگیری از ثبت دو سفارش هنگام بازگشت همزمان
        $lock = pSQL(_DB_PREFIX_ . 'sepordeh_' . $idCart);
        if (!Db::getInstance()->getValue("SELECT GET_LOCK('" . $lock . "', 25)", false)) {
            return $this->sepordehFail($this->module->sepordehT('تراکنش در حال بررسی است. چند لحظه بعد صفحه را تازه کنید.'));
        }
        $error = $this->sepordehHandleCallback($idCart);
        Db::getInstance()->getValue("SELECT RELEASE_LOCK('" . $lock . "')", false);

        if ($error !== null) {
            return $this->sepordehFail($error[0], $error[1]);
        }

        $cart = new Cart($idCart);
        $customer = new Customer((int) $cart->id_customer);
        Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, array(
            'id_cart' => $idCart,
            'id_module' => (int) $this->module->id,
            'key' => $customer->secure_key,
        )));
    }

    /** خروجی: null در صورت موفقیت، وگرنه array(پیام, کد خطا) */
    private function sepordehHandleCallback($idCart)
    {
        $db = Db::getInstance();
        $cart = new Cart($idCart);
        if (!Validate::isLoadedObject($cart)) {
            return array($this->module->sepordehT('سفارش معتبر نیست .'), '');
        }

        // ممکن است نشست مشتری هنگام بازگشت از بانک از بین رفته باشد
        $customer = new Customer((int) $cart->id_customer);
        $this->context->cart = $cart;
        $this->context->customer = $customer;
        $this->context->currency = new Currency((int) $cart->id_currency);
        $this->context->language = new Language((int) $cart->id_lang);

        $idOrder = (int) $db->getValue('SELECT id_order FROM `' . _DB_PREFIX_ . 'orders` WHERE id_cart = ' . $idCart, false);
        if ($idOrder) {
            $order = new Order($idOrder);
            return $order->module === 'sepordeh' ? null : array($this->module->sepordehT('سفارش معتبر نیست .'), '');
        }

        $authority = trim((string) Tools::getValue('authority'));
        if ($authority === '') {
            PrestaShopLogger::addLog('Sepordeh: no authority, received: ' . implode(', ', array_map('pSQL', array_keys($_GET + $_POST))), 2);
            return array($this->module->sepordehT('تراکنش انجام نشد .'), '');
        }

        $result = $this->module->sepordehApiRequest('/merchant/invoices/verify', array(
            'merchant' => $this->module->sepordehMerchant(),
            'authority' => $authority,
        ));
        if (is_string($result)) {
            return array($result, '');
        }
        if ((int) $result->status === 101) {
            return array($this->module->sepordehT('این تراکنش قبلا تایید شده اما سفارش پرداخت‌شده ثبت نشده است. لطفا با پشتیبانی تماس بگیرید.'), 101);
        }
        if ((int) $result->status !== 200 || empty($result->information->invoice_id)) {
            return array(isset($result->message) ? $result->message : $this->module->sepordehT('تایید پرداخت ناموفق بود'), $result->status);
        }

        $invoiceId = (string) $result->information->invoice_id;
        $invoice = $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'sepordeh_invoice`
            WHERE invoice_id = \'' . pSQL($invoiceId) . '\' AND id_cart = ' . $idCart, false);

        if (!$invoice
            || (int) $invoice['sandbox'] !== (int) Configuration::get('SEPORDEH_SANDBOX')
            || (int) $invoice['amount'] !== $this->module->sepordehGetAmount($cart)) {
            return array($this->module->sepordehT('اطلاعات تراکنش با سفارش مطابقت ندارد. شناسه فاکتور: ') . $invoiceId, '');
        }

        $card = isset($result->information->card) ? (string) $result->information->card : '';
        $where = 'invoice_id = \'' . pSQL($invoiceId) . '\'';
        $db->update('sepordeh_invoice', array('authority' => pSQL($authority), 'card' => pSQL($card)), $where);

        $this->module->validateOrder(
            $idCart,
            (int) Configuration::get('PS_OS_PAYMENT'),
            (float) $cart->getOrderTotal(true, Cart::BOTH),
            $this->module->displayName,
            null,
            array('transaction_id' => $invoiceId),
            (int) $cart->id_currency,
            false,
            $customer->secure_key
        );

        $idOrder = (int) $this->module->currentOrder;
        $db->update('sepordeh_invoice', array('id_order' => $idOrder), $where);
        Hook::exec('actionSepordehSuccess', array('id_order' => $idOrder, 'invoice_id' => $invoiceId));

        return null;
    }
}
