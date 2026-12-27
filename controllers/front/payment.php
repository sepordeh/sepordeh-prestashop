<?php
require_once _PS_MODULE_DIR_ . 'sepordeh/classes/SepordehFrontController.php';

class SepordehPaymentModuleFrontController extends SepordehFrontController
{
    public function postProcess()
    {
        $cart = $this->context->cart;
        if (!$this->module->active || !Configuration::get('SEPORDEH_ENABLED')
            || !Validate::isLoadedObject($cart) || !$cart->id_customer || !$cart->id_address_invoice
            || $cart->orderExists() || !$cart->nbProducts()) {
            Tools::redirect($this->sepordehCheckoutUrl());
        }

        $customer = new Customer((int) $cart->id_customer);
        $address = new Address((int) $cart->id_address_invoice);
        $amount = $this->module->sepordehGetAmount($cart);

        $products = array();
        foreach ($cart->getProducts() as $product) {
            $products[] = $product['name'] . ' (' . $product['cart_quantity'] . ')';
        }
        $description = $this->module->sepordehT('خریدار : ') . $customer->firstname . ' ' . $customer->lastname
            . $this->module->sepordehT(' | محصولات : ') . implode(' - ', $products);
        Hook::exec('actionSepordehDescription', array('description' => &$description, 'cart' => $cart));

        $phone = $address->phone_mobile ? $address->phone_mobile : $address->phone;
        $phone = str_replace(array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'), range(0, 9), $phone);
        $phone = str_replace(array('٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'), range(0, 9), $phone);

        $result = $this->module->sepordehApiRequest('/merchant/invoices/add', array(
            'merchant' => $this->module->sepordehMerchant(),
            'amount' => $amount,
            'callback' => $this->context->link->getModuleLink('sepordeh', 'callback', array(
                'id_cart' => (int) $cart->id,
                'sp_key' => $this->module->sepordehCallbackToken($cart->id),
            ), true),
            'orderId' => (int) $cart->id,
            'phone' => preg_replace('/\D/', '', $phone),
            'email' => $customer->email,
            'description' => $description,
        ));

        if (is_string($result) || (int) $result->status !== 200 || empty($result->information->invoice_id)) {
            $message = is_string($result) ? $result : (isset($result->message) ? $result->message : $this->module->sepordehT('خطای نامشخص'));
            return $this->sepordehFail($message);
        }

        $invoiceId = (string) $result->information->invoice_id;
        $saved = Db::getInstance()->insert('sepordeh_invoice', array(
            'invoice_id' => pSQL($invoiceId),
            'id_cart' => (int) $cart->id,
            'amount' => (int) $amount,
            'sandbox' => (int) Configuration::get('SEPORDEH_SANDBOX'),
            'date_add' => date('Y-m-d H:i:s'),
        ), false, false, Db::REPLACE);
        if (!$saved) {
            return $this->sepordehFail($this->module->sepordehT('ثبت فاکتور در فروشگاه ناموفق بود.'));
        }

        $path = Configuration::get('SEPORDEH_AUTOMATIC')
            ? '/merchant/invoices/pay/automatic:true/id:'
            : '/merchant/invoices/pay/id:';
        Tools::redirect($this->module->sepordehBaseUrl() . $path . rawurlencode($invoiceId));
    }
}
