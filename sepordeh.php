<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Sepordeh extends PaymentModule
{
    const LIVE_URL = 'https://api.sepordeh.com';
    const SANDBOX_URL = 'https://sandbox.sepordeh.com';
    const SANDBOX_MERCHANT = 'XXXXXXXXXXXXXXXXXXXXX:XXXXXXXXXXXXXXXX';

    public function __construct()
    {
        $this->name = 'sepordeh';
        $this->tab = 'payments_gateways';
        $this->version = '1.1.2';
        $this->author = 'Sepordeh';
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        $this->controllers = array('payment', 'callback');
        $this->ps_versions_compliancy = array('min' => '1.6.0.0', 'max' => _PS_VERSION_);
        parent::__construct();

        $this->displayName = $this->sepordehT('پرداخت آنلاین سپرده');
        $this->description = $this->sepordehT('درگاه پرداخت سپرده برای پرستاشاپ');
        if (!Configuration::get('SEPORDEH_SANDBOX') && !Configuration::get('SEPORDEH_MERCHANT')) {
            $this->warning = $this->sepordehT('مرچنت کد درگاه سپرده خالی است.');
        }
    }

    private function sepordehDefaults()
    {
        return array(
            'SEPORDEH_MERCHANT' => '',
            'SEPORDEH_ENABLED' => 1,
            'SEPORDEH_AUTOMATIC' => 1,
            'SEPORDEH_SANDBOX' => 0,
            'SEPORDEH_TITLE' => 'پرداخت آنلاین سپرده',
            'SEPORDEH_DESC' => 'پرداخت امن به وسیله کلیه کارت های عضو شتاب از طریق درگاه سپرده',
            'SEPORDEH_SHOW_LOGO' => 1,
            'SEPORDEH_LOGO' => '',
            'SEPORDEH_SUCCESS' => 'با تشکر از شما . سفارش شما با موفقیت پرداخت شد .',
            'SEPORDEH_FAILED' => 'پرداخت شما ناموفق بوده است . لطفا مجددا تلاش نمایید یا در صورت بروز اشکال با مدیر سایت تماس بگیرید .',
        );
    }

    private $sepordehLangKeys = array('SEPORDEH_TITLE', 'SEPORDEH_DESC', 'SEPORDEH_SUCCESS', 'SEPORDEH_FAILED');

    public function sepordehIsFarsi($idLang = null)
    {
        $iso = $idLang ? Language::getIsoById((int) $idLang)
            : (isset($this->context->language) ? $this->context->language->iso_code : 'fa');

        return $iso === 'fa';
    }

    /** متن فارسی، کلید ترجمه است؛ برای زبان‌های دیگر انگلیسی نمایش داده می‌شود */
    public function sepordehT($text, $idLang = null)
    {
        static $english = null;
        if ($english === null) {
            $english = include dirname(__FILE__) . '/classes/en.php';
        }

        return !$this->sepordehIsFarsi($idLang) && isset($english[$text]) ? $english[$text] : $text;
    }

    /** مقدار تنظیمات چندزبانه */
    public function sepordehText($key, $idLang = null)
    {
        $idLang = (int) ($idLang ? $idLang : $this->context->language->id);
        $value = (string) Configuration::get($key, $idLang);
        $defaults = $this->sepordehDefaults();
        if ($value === '' || $value === $defaults[$key]) {
            return $this->sepordehT($defaults[$key], $idLang);
        }

        return $value;
    }

    public function install()
    {
        if (!function_exists('curl_init')) {
            $this->_errors[] = $this->sepordehT('افزونه cURL در PHP فعال نیست.');
            return false;
        }
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'sepordeh_invoice` (
            `invoice_id` VARCHAR(100) NOT NULL,
            `id_cart` INT UNSIGNED NOT NULL,
            `id_order` INT UNSIGNED NOT NULL DEFAULT 0,
            `amount` BIGINT NOT NULL,
            `sandbox` TINYINT(1) NOT NULL,
            `authority` VARCHAR(191) NOT NULL DEFAULT \'\',
            `card` VARCHAR(64) NOT NULL DEFAULT \'\',
            `date_add` DATETIME NOT NULL,
            PRIMARY KEY (`invoice_id`), KEY (`id_cart`), KEY (`id_order`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8';

        if (!Db::getInstance()->execute($sql) || !parent::install()) {
            return false;
        }
        foreach ($this->sepordehDefaults() as $key => $value) {
            if (Configuration::get($key) === false) {
                Configuration::updateValue($key, $value);
            }
        }
        $hooks = array('displayPaymentReturn', 'displayAdminOrder');
        if ($this->sepordehIsModern()) {
            $hooks[] = 'paymentOptions';
            $hooks[] = 'displayAdminAfterHeader';
        } else {
            $hooks[] = 'displayPayment';
            $hooks[] = 'displayBackOfficeTop';
        }
        foreach ($hooks as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
        }
        return true;
    }

    /** جدول تراکنش‌ها عمدا حذف نمی‌شود تا سابقه پرداخت‌ها باقی بماند */
    public function uninstall()
    {
        foreach (array_keys($this->sepordehDefaults()) as $key) {
            Configuration::deleteByName($key);
        }
        return parent::uninstall();
    }

    public function sepordehIsModern()
    {
        return version_compare(_PS_VERSION_, '1.7.0.0', '>=');
    }

    /* ---------- تنظیمات ---------- */

    public function getContent()
    {
        $html = '';
        if (Tools::isSubmit('submitSepordeh')) {
            foreach (array_keys($this->sepordehDefaults()) as $key) {
                if (in_array($key, $this->sepordehLangKeys)) {
                    $values = array();
                    foreach (Language::getLanguages(false) as $language) {
                        $id = (int) $language['id_lang'];
                        $values[$id] = trim((string) Tools::getValue($key . '_' . $id));
                    }
                    Configuration::updateValue($key, $values);
                } elseif ($key !== 'SEPORDEH_LOGO') {
                    Configuration::updateValue($key, trim((string) Tools::getValue($key)));
                }
            }
            $error = $this->sepordehSaveLogo();
            $html .= $error ? $this->displayError($error) : $this->displayConfirmation($this->sepordehT('تنظیمات ذخیره شد.'));
        }

        if (Configuration::get('SEPORDEH_SANDBOX')) {
            $html .= $this->displayWarning($this->sepordehT('وضعیت: حالت آزمایشی؛ پرداخت واقعی انجام نمی‌شود.'));
        } elseif (!Configuration::get('SEPORDEH_MERCHANT')) {
            $html .= $this->displayWarning($this->sepordehT('وضعیت: مرچنت کد وارد نشده است.'));
        } else {
            $html .= $this->displayConfirmation($this->sepordehT('وضعیت: مرچنت کد ثبت شده است.'));
        }

        return $html . $this->sepordehRenderForm();
    }

    private function sepordehSaveLogo()
    {
        if (Tools::getValue('SEPORDEH_LOGO_RESET')) {
            Configuration::updateValue('SEPORDEH_LOGO', '');
        }
        if (empty($_FILES['SEPORDEH_LOGO_FILE']['tmp_name'])) {
            return '';
        }
        $file = $_FILES['SEPORDEH_LOGO_FILE'];
        $error = ImageManager::validateUpload($file, 2000000);
        if ($error) {
            return $error;
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('png', 'jpg', 'jpeg', 'gif')) || !getimagesize($file['tmp_name'])) {
            return $this->sepordehT('فرمت تصویر مجاز نیست.');
        }
        $name = 'custom_' . time() . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $this->getLocalPath() . 'views/img/' . $name)) {
            return $this->sepordehT('ذخیره تصویر ناموفق بود. دسترسی پوشه views/img را بررسی کنید.');
        }
        Configuration::updateValue('SEPORDEH_LOGO', $name);
        return '';
    }

    private function sepordehField($type, $name, $label, $desc = '')
    {
        $field = array('type' => $type, 'name' => $name, 'label' => $label, 'desc' => $desc);
        if (in_array($name, $this->sepordehLangKeys)) {
            $field['lang'] = true;
        }
        if ($type === 'switch') {
            $field['is_bool'] = true;
            $field['values'] = array(
                array('id' => $name . '_on', 'value' => 1, 'label' => $this->sepordehT('بله')),
                array('id' => $name . '_off', 'value' => 0, 'label' => $this->sepordehT('خیر')),
            );
        }
        return $field;
    }

    private function sepordehRenderForm()
    {
        $logo = $this->sepordehGetLogoUrl(true);
        $preview = $logo ? '<img src="' . htmlspecialchars($logo) . '" style="max-width:180px;max-height:80px"><br>' : '';

        $form = array('form' => array(
            'legend' => array('title' => $this->sepordehT('تنظیمات درگاه سپرده'), 'icon' => 'icon-cogs'),
            'input' => array(
                $this->sepordehField('text', 'SEPORDEH_MERCHANT', $this->sepordehT('مرچنت کد'), $this->sepordehT('از بخش کسب‌وکارها در پنل sepordeh.com دریافت کنید.')),
                $this->sepordehField('switch', 'SEPORDEH_ENABLED', $this->sepordehT('فعالسازی درگاه')),
                $this->sepordehField('switch', 'SEPORDEH_AUTOMATIC', $this->sepordehT('درگاه مستقیم'), $this->sepordehT('انتقال مستقیم به درگاه پرداخت')),
                $this->sepordehField('switch', 'SEPORDEH_SANDBOX', $this->sepordehT('حالت آزمایشی (Sandbox)'), $this->sepordehT('در فروشگاهی که پرداخت واقعی دریافت می‌کند فعال نکنید.')),
                $this->sepordehField('text', 'SEPORDEH_TITLE', $this->sepordehT('عنوان درگاه')),
                $this->sepordehField('text', 'SEPORDEH_DESC', $this->sepordehT('توضیحات درگاه')),
                $this->sepordehField('switch', 'SEPORDEH_SHOW_LOGO', $this->sepordehT('نمایش لوگو در تسویه‌حساب')),
                $this->sepordehField('file', 'SEPORDEH_LOGO_FILE', $this->sepordehT('لوگوی دلخواه'), $preview . $this->sepordehT('PNG، JPG یا GIF. پس از انتخاب، دکمه ذخیره را بزنید.')),
                $this->sepordehField('switch', 'SEPORDEH_LOGO_RESET', $this->sepordehT('بازگشت به لوگوی پیش‌فرض')),
                $this->sepordehField('textarea', 'SEPORDEH_SUCCESS', $this->sepordehT('پیام پرداخت موفق'), $this->sepordehT('{transaction_id} کد تراکنش را نمایش می‌دهد.')),
                $this->sepordehField('textarea', 'SEPORDEH_FAILED', $this->sepordehT('پیام پرداخت ناموفق'), $this->sepordehT('{fault} دلیل خطا را نمایش می‌دهد.')),
            ),
            'submit' => array('title' => $this->sepordehT('ذخیره تغییرات')),
        ));

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->languages = $this->context->controller->getLanguages();
        $helper->id_language = (int) $this->context->language->id;
        $helper->submit_action = 'submitSepordeh';
        foreach (array_keys($this->sepordehDefaults()) as $key) {
            if (in_array($key, $this->sepordehLangKeys)) {
                $helper->fields_value[$key] = array();
                foreach (Language::getLanguages(false) as $language) {
                    $id = (int) $language['id_lang'];
                    $helper->fields_value[$key][$id] = $this->sepordehText($key, $id);
                }
            } else {
                $helper->fields_value[$key] = Configuration::get($key);
            }
        }
        $helper->fields_value['SEPORDEH_LOGO_RESET'] = 0;

        return $helper->generateForm(array($form));
    }

    /* ---------- اعلان مدیریت ---------- */

    private function sepordehAdminNotice()
    {
        static $printed = false;
        if ($printed || !Configuration::get('SEPORDEH_ENABLED')) {
            return '';
        }
        if (Configuration::get('SEPORDEH_SANDBOX')) {
            $message = $this->sepordehT('درگاه سپرده در حالت آزمایشی است و پول واقعی دریافت نمی‌شود.');
        } elseif (!Configuration::get('SEPORDEH_MERCHANT')) {
            $message = $this->sepordehT('مرچنت کد درگاه سپرده خالی است.');
        } else {
            return '';
        }
        $printed = true;
        $url = $this->context->link->getAdminLink('AdminModules') . '&configure=' . $this->name;

        return '<div class="alert alert-warning">' . $message
            . ' <a href="' . htmlspecialchars($url) . '">' . $this->sepordehT('تنظیمات درگاه') . '</a></div>';
    }

    public function hookDisplayAdminAfterHeader()
    {
        return $this->sepordehAdminNotice();
    }

    public function hookDisplayBackOfficeTop()
    {
        // در 1.6 این هوک داخل نوار بالا چاپ می‌شود؛ پیام را به هشدارهای استاندارد صفحه (با دکمه بستن) می‌فرستیم
        $notice = $this->sepordehAdminNotice();
        if ($notice !== '' && isset($this->context->controller->warnings)) {
            $this->context->controller->warnings[] = strip_tags($notice, '<a>');
        }

        return '';
    }

    public function hookDisplayAdminOrder($params)
    {
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'sepordeh_invoice`
            WHERE id_order = ' . (int) $params['id_order']);
        if (!$rows) {
            return '';
        }
        $this->context->smarty->assign(array(
            'sepordeh_rows' => $rows,
            'sepordeh_labels' => array(
                'title' => $this->sepordehT('تراکنش سپرده'),
                'test' => $this->sepordehT('پرداخت آزمایشی (Sandbox)'),
                'tracking' => $this->sepordehT('کد رهگیری'),
                'card' => $this->sepordehT('شماره کارت'),
                'authority' => $this->sepordehT('شماره تراکنش'),
            ),
        ));
        return $this->display(__FILE__, 'views/templates/hook/admin_order.tpl');
    }

    /* ---------- تسویه‌حساب ---------- */

    public function sepordehGetLogoUrl($ignoreVisibility = false)
    {
        if (!$ignoreVisibility && !Configuration::get('SEPORDEH_SHOW_LOGO')) {
            return '';
        }
        foreach (array((string) Configuration::get('SEPORDEH_LOGO'), 'logo.png') as $file) {
            if ($file !== '' && is_file($this->getLocalPath() . 'views/img/' . $file)) {
                return $this->getPathUri() . 'views/img/' . $file;
            }
        }
        return '';
    }

    private function sepordehIsAvailable($cart)
    {
        if (!$this->active || !Configuration::get('SEPORDEH_ENABLED')) {
            return false;
        }
        $currencies = $this->getCurrency((int) $cart->id_currency);
        foreach ((array) $currencies as $currency) {
            if (isset($currency['id_currency']) && $currency['id_currency'] == $cart->id_currency) {
                return true;
            }
        }
        return false;
    }

    private function sepordehCheckoutDescription()
    {
        $text = (string) $this->sepordehText('SEPORDEH_DESC');
        if (Configuration::get('SEPORDEH_SANDBOX')) {
            $text .= $this->sepordehT(' (حالت آزمایشی: پرداخت واقعی انجام نمی‌شود)');
        }
        return $text;
    }

    public function hookPaymentOptions($params)
    {
        if (!$this->sepordehIsAvailable($params['cart'])) {
            return array();
        }
        $option = new \PrestaShop\PrestaShop\Core\Payment\PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText((string) $this->sepordehText('SEPORDEH_TITLE'))
            ->setAction($this->context->link->getModuleLink($this->name, 'payment', array(), true))
            ->setAdditionalInformation('<style>img[src*="modules/sepordeh/views/img/"]{max-height:32px!important;max-width:120px!important;width:auto!important;height:auto!important;vertical-align:middle;margin:0 8px}</style><p>' . htmlspecialchars($this->sepordehCheckoutDescription()) . '</p>');
        if ($logo = $this->sepordehGetLogoUrl()) {
            $option->setLogo($logo);
        }
        return array($option);
    }

    public function hookDisplayPayment($params)
    {
        if (!$this->sepordehIsAvailable($params['cart'])) {
            return '';
        }
        $this->context->smarty->assign(array(
            'sepordeh_action' => $this->context->link->getModuleLink($this->name, 'payment', array(), true),
            'sepordeh_title' => $this->sepordehText('SEPORDEH_TITLE'),
            'sepordeh_desc' => $this->sepordehCheckoutDescription(),
            'sepordeh_logo' => $this->sepordehGetLogoUrl(),
        ));
        return $this->display(__FILE__, 'views/templates/hook/payment.tpl');
    }

    public function hookDisplayPaymentReturn($params)
    {
        $order = isset($params['order']) ? $params['order'] : (isset($params['objOrder']) ? $params['objOrder'] : null);
        if (!$order || $order->module !== $this->name) {
            return '';
        }
        $invoice = Db::getInstance()->getValue('SELECT invoice_id FROM `' . _DB_PREFIX_ . 'sepordeh_invoice`
            WHERE id_order = ' . (int) $order->id);
        $this->context->smarty->assign('sepordeh_message', str_replace(
            '{transaction_id}', (string) $invoice, (string) $this->sepordehText('SEPORDEH_SUCCESS')
        ));
        return $this->display(__FILE__, 'views/templates/hook/payment_return.tpl');
    }

    /* ---------- ارتباط با سپرده ---------- */

    public function sepordehBaseUrl()
    {
        return Configuration::get('SEPORDEH_SANDBOX') ? self::SANDBOX_URL : self::LIVE_URL;
    }

    public function sepordehMerchant()
    {
        return Configuration::get('SEPORDEH_SANDBOX') ? self::SANDBOX_MERCHANT : (string) Configuration::get('SEPORDEH_MERCHANT');
    }

    /** خروجی: آبجکت پاسخ یا رشته خطا */
    public function sepordehApiRequest($path, array $body)
    {
        $ch = curl_init($this->sepordehBaseUrl() . $path);
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($body, '', '&'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'Official Sepordeh PrestaShop Module',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ));
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }
        if ($response === false) {
            return $error ? $error : $this->sepordehT('خطا در اتصال به سپرده');
        }
        $result = json_decode($response);
        if (!is_object($result) || !isset($result->status)) {
            return $this->sepordehT('پاسخ نامعتبر از سرور سپرده') . ' (HTTP ' . $httpCode . ')';
        }
        return $result;
    }

    /** مبلغ سبد به تومان */
    public function sepordehGetAmount(Cart $cart)
    {
        $currency = new Currency((int) $cart->id_currency);
        $code = strtolower($currency->iso_code);
        $amount = (float) $cart->getOrderTotal(true, Cart::BOTH);

        $factors = array('irht' => 1000, 'irhr' => 100, 'irr' => 0.1);
        if (isset($factors[$code])) {
            $amount *= $factors[$code];
        }
        $amount = (int) round($amount);
        // ماژول‌های دیگر می‌توانند مبلغ را تغییر دهند
        Hook::exec('actionSepordehAmount', array('amount' => &$amount, 'cart' => $cart));

        return (int) $amount;
    }

    public function sepordehCallbackToken($idCart)
    {
        return hash_hmac('sha256', 'sepordeh' . (int) $idCart, _COOKIE_KEY_);
    }
}
