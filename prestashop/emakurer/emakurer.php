<?php
/**
 * EMA Kurer carrier module for PrestaShop 8 and 9.
 *
 * @author EMA Kurer ApS
 * @copyright EMA Kurer ApS
 * @license GPL-2.0-or-later
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/EmaKurerCoverage.php';
require_once dirname(__FILE__) . '/classes/EmaKurerCutoff.php';
require_once dirname(__FILE__) . '/classes/EmaKurerPrice.php';
require_once dirname(__FILE__) . '/classes/EmaKurerPayload.php';
require_once dirname(__FILE__) . '/classes/EmaKurerRating.php';
require_once dirname(__FILE__) . '/classes/EmaKurerHttpTransport.php';
require_once dirname(__FILE__) . '/classes/EmaKurerCurlTransport.php';
require_once dirname(__FILE__) . '/classes/EmaKurerApiClient.php';
require_once dirname(__FILE__) . '/classes/EmaKurerShipmentStore.php';
require_once dirname(__FILE__) . '/classes/EmaKurerPrestaShopStore.php';
require_once dirname(__FILE__) . '/classes/EmaKurerShipment.php';

class Emakurer extends CarrierModule
{
    const CONFIG_API_KEY = 'EMAKURER_API_KEY';
    const CONFIG_API_BASE_URL = 'EMAKURER_API_BASE_URL';
    const CONFIG_PRICE = 'EMAKURER_PRICE';
    const CONFIG_CUTOFF = 'EMAKURER_CUTOFF';
    const CONFIG_AUTO_STATUS = 'EMAKURER_AUTO_STATUS';
    const CONFIG_TRACKING_EMAIL = 'EMAKURER_TRACKING_EMAIL';
    const CONFIG_CARRIER_ID = 'EMAKURER_CARRIER_ID';
    const CONFIG_CARRIER_REF = 'EMAKURER_CARRIER_REF';

    /** @var int */
    public $id_carrier;

    public function __construct()
    {
        $this->name = 'emakurer';
        $this->tab = 'shipping_logistics';
        $this->version = '1.0.0';
        $this->author = 'EMA Kurer ApS';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '8.0.0', 'max' => '9.99.99');
        $this->controllers = array();

        parent::__construct();

        $this->displayName = $this->l('EMA Kurer');
        $this->description = $this->l('Aftenlevering kl. 18:15–22:30 til Sjælland. Tørre pakker. Opretter pakken hos EMA Kurer og gemmer tracking.');
        $this->confirmUninstall = $this->l('Fjern EMA Kurer-fragtmetoden og modulets indstillinger?');

        $this->id_carrier = $this->getCurrentCarrierId();
    }

    /**
     * @return bool
     */
    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->installConfiguration()
            && $this->installCarrier()
            && $this->registerHook('actionCarrierUpdate')
            && $this->registerHook('displayAdminOrderSide')
            && $this->registerHook('displayAdminOrder')
            && $this->registerHook('actionOrderStatusPostUpdate')
            && $this->registerHook('actionValidateOrder')
            && $this->registerHook('displayCarrierExtraContent')
            && $this->registerHook('displayOrderDetail')
            && $this->registerHook('displayOrderConfirmation')
            && $this->registerHook('actionAdminControllerSetMedia');
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        $this->uninstallCarrier();
        $this->uninstallConfiguration();
        include dirname(__FILE__) . '/sql/uninstall.php';

        return parent::uninstall();
    }

    /**
     * @return bool
     */
    protected function installTables()
    {
        return (bool) include dirname(__FILE__) . '/sql/install.php';
    }

    /**
     * @return bool
     */
    protected function installConfiguration()
    {
        $payment = (int) Configuration::get('PS_OS_PAYMENT');

        return Configuration::updateValue(self::CONFIG_API_KEY, '')
            && Configuration::updateValue(self::CONFIG_API_BASE_URL, EmaKurerApiClient::DEFAULT_BASE_URL)
            && Configuration::updateValue(self::CONFIG_PRICE, EmaKurerPrice::DEFAULT_DKK)
            && Configuration::updateValue(self::CONFIG_CUTOFF, EmaKurerCutoff::DEFAULT_TIME)
            && Configuration::updateValue(self::CONFIG_AUTO_STATUS, $payment > 0 ? $payment : 0)
            && Configuration::updateValue(self::CONFIG_TRACKING_EMAIL, 0);
    }

    /**
     * @return void
     */
    protected function uninstallConfiguration()
    {
        $keys = array(
            self::CONFIG_API_KEY,
            self::CONFIG_API_BASE_URL,
            self::CONFIG_PRICE,
            self::CONFIG_CUTOFF,
            self::CONFIG_AUTO_STATUS,
            self::CONFIG_TRACKING_EMAIL,
            self::CONFIG_CARRIER_ID,
            self::CONFIG_CARRIER_REF,
        );
        foreach ($keys as $key) {
            Configuration::deleteByName($key);
        }
    }

    /**
     * @return bool
     */
    protected function installCarrier()
    {
        $carrier = new Carrier();
        $carrier->name = 'EMA Kurer';
        $carrier->is_module = true;
        $carrier->active = true;
        $carrier->deleted = 0;
        $carrier->shipping_handling = false;
        $carrier->range_behavior = 0;
        $carrier->need_range = true;
        $carrier->shipping_external = true;
        $carrier->external_module_name = $this->name;
        $carrier->shipping_method = Carrier::SHIPPING_METHOD_WEIGHT;
        $carrier->url = '';
        $carrier->grade = 0;

        foreach (Language::getLanguages(false) as $language) {
            $carrier->delay[(int) $language['id_lang']] = 'Aftenlevering kl. 18:15–22:30 på Sjælland';
        }

        if (!$carrier->add()) {
            return false;
        }

        $groups = Group::getGroups((int) Configuration::get('PS_LANG_DEFAULT'));
        foreach ($groups as $group) {
            Db::getInstance()->insert('carrier_group', array(
                'id_carrier' => (int) $carrier->id,
                'id_group' => (int) $group['id_group'],
            ));
        }

        $range = new RangeWeight();
        $range->id_carrier = (int) $carrier->id;
        $range->delimiter1 = '0';
        $range->delimiter2 = '11';
        $range->add();

        $zones = Zone::getZones(true);
        foreach ($zones as $zone) {
            Db::getInstance()->insert('carrier_zone', array(
                'id_carrier' => (int) $carrier->id,
                'id_zone' => (int) $zone['id_zone'],
            ));
            if ($range->id) {
                Db::getInstance()->insert('delivery', array(
                    'id_carrier' => (int) $carrier->id,
                    'id_range_price' => 0,
                    'id_range_weight' => (int) $range->id,
                    'id_zone' => (int) $zone['id_zone'],
                    'price' => 0,
                ));
            }
        }

        $logo = dirname(__FILE__) . '/logo.png';
        if (file_exists($logo) && defined('_PS_SHIP_IMG_DIR_')) {
            @copy($logo, _PS_SHIP_IMG_DIR_ . (int) $carrier->id . '.jpg');
        }

        Configuration::updateValue(self::CONFIG_CARRIER_ID, (int) $carrier->id);
        Configuration::updateValue(self::CONFIG_CARRIER_REF, (int) $carrier->id);

        return true;
    }

    /**
     * @return void
     */
    protected function uninstallCarrier()
    {
        $id = $this->getCurrentCarrierId();
        if ($id <= 0) {
            return;
        }
        $carrier = new Carrier($id);
        if (Validate::isLoadedObject($carrier)) {
            $carrier->deleted = 1;
            $carrier->update();
        }
    }

    /**
     * @return int
     */
    public function getCurrentCarrierId()
    {
        $reference = (int) Configuration::get(self::CONFIG_CARRIER_REF);
        if ($reference > 0) {
            $id = (int) Db::getInstance()->getValue(
                'SELECT `id_carrier` FROM `' . _DB_PREFIX_ . 'carrier`
                WHERE `id_reference` = ' . $reference . ' AND `deleted` = 0
                ORDER BY `id_carrier` DESC'
            );
            if ($id > 0) {
                return $id;
            }
        }

        return (int) Configuration::get(self::CONFIG_CARRIER_ID);
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return void
     */
    public function hookActionCarrierUpdate($params)
    {
        $oldId = isset($params['id_carrier']) ? (int) $params['id_carrier'] : 0;
        $stored = (int) Configuration::get(self::CONFIG_CARRIER_ID);
        if ($oldId > 0 && $oldId === $stored && isset($params['carrier']) && is_object($params['carrier'])) {
            Configuration::updateValue(self::CONFIG_CARRIER_ID, (int) $params['carrier']->id);
            if (!empty($params['carrier']->id_reference)) {
                Configuration::updateValue(self::CONFIG_CARRIER_REF, (int) $params['carrier']->id_reference);
            }
        }
    }

    /**
     * @return string
     */
    public function getContent()
    {
        $output = '';
        $this->handleAdminActions($output);

        if (Tools::isSubmit('submitEmakurerConfig')) {
            $output .= $this->saveConfiguration();
        }

        return $output . $this->renderStatus() . $this->renderForm();
    }

    /**
     * @param string $output
     *
     * @return void
     */
    protected function handleAdminActions(&$output)
    {
        $action = Tools::getValue('ema_action');
        if ('' === $action || false === $action) {
            return;
        }

        $orderId = (int) Tools::getValue('id_order');
        if ('label' === $action) {
            $this->downloadLabel($orderId);
        }
        if ('create' === $action && $orderId > 0) {
            $result = $this->ensureShipmentForOrder($orderId, true);
            if ($result['ok']) {
                $output .= $this->displayConfirmation($this->l('Pakken er oprettet hos EMA Kurer.'));
            } else {
                $output .= $this->displayError($result['error']);
            }
        }
        if ('test' === $action) {
            $health = $this->apiClient()->health();
            if ($health['ok']) {
                $mode = $health['test'] ? $this->l('test') : $this->l('live');
                $output .= $this->displayConfirmation($this->l('Forbindelsen til EMA Kurer virker.') . ' (' . $mode . ')');
            } else {
                $output .= $this->displayError('' !== $health['error'] ? $health['error'] : $this->l('Forbindelsen fejlede.'));
            }
        }
    }

    /**
     * @return string
     */
    protected function saveConfiguration()
    {
        $apiKey = trim((string) Tools::getValue(self::CONFIG_API_KEY));
        $baseUrl = EmaKurerApiClient::normalizeBaseUrl(Tools::getValue(self::CONFIG_API_BASE_URL));
        $price = EmaKurerPrice::parse(Tools::getValue(self::CONFIG_PRICE));
        $cutoff = EmaKurerCutoff::normalize(Tools::getValue(self::CONFIG_CUTOFF));
        $status = (int) Tools::getValue(self::CONFIG_AUTO_STATUS);
        $email = (int) Tools::getValue(self::CONFIG_TRACKING_EMAIL) ? 1 : 0;

        if (null === $price) {
            return $this->displayError($this->l('Fragtprisen skal være et beløb i DKK, 0 eller højere.'));
        }

        if ('' !== $apiKey) {
            Configuration::updateValue(self::CONFIG_API_KEY, $apiKey);
        }
        Configuration::updateValue(self::CONFIG_API_BASE_URL, $baseUrl);
        Configuration::updateValue(self::CONFIG_PRICE, $price);
        Configuration::updateValue(self::CONFIG_CUTOFF, $cutoff);
        Configuration::updateValue(self::CONFIG_AUTO_STATUS, $status);
        Configuration::updateValue(self::CONFIG_TRACKING_EMAIL, $email);

        return $this->displayConfirmation($this->l('Indstillingerne er gemt.'));
    }

    /**
     * @return string
     */
    protected function renderStatus()
    {
        $ready = '' !== trim((string) Configuration::get(self::CONFIG_API_KEY))
            && null !== EmaKurerPrice::parse(Configuration::get(self::CONFIG_PRICE));
        $testUrl = $this->adminModuleLink(array('ema_action' => 'test'));

        $this->context->smarty->assign(array(
            'emakurer_ready' => $ready,
            'emakurer_test_url' => $testUrl,
            'emakurer_portal' => 'https://portal.emakurer.dk',
        ));

        return $this->display(__FILE__, 'views/templates/admin/status.tpl');
    }

    /**
     * @return string
     */
    protected function renderForm()
    {
        $states = OrderState::getOrderStates((int) $this->context->language->id);
        $statusOptions = array(
            array('id' => 0, 'name' => $this->l('Opret ikke automatisk')),
        );
        foreach ($states as $state) {
            $statusOptions[] = array(
                'id' => (int) $state['id_order_state'],
                'name' => $state['name'],
            );
        }

        $fieldsForm = array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('EMA Kurer'),
                    'icon' => 'icon-truck',
                ),
                'description' => $this->l('Opret API-nøglen på portal.emakurer.dk under Opsætning og vejledning. Prisen er det beløb kunden betaler i DKK. Kun tørre pakker på Sjælland.'),
                'input' => array(
                    array(
                        'type' => 'text',
                        'label' => $this->l('API-nøgle'),
                        'name' => self::CONFIG_API_KEY,
                        'desc' => $this->l('Nøglen fra kundeportalen. Lad feltet stå tomt for at beholde den gemte nøgle. Nøglen vises ikke for kunden.'),
                        'autocomplete' => false,
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('API-adresse'),
                        'name' => self::CONFIG_API_BASE_URL,
                        'desc' => $this->l('Lad feltet stå, medmindre EMA Kurer har givet jer en anden adresse.'),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Fragtpris (DKK)'),
                        'name' => self::CONFIG_PRICE,
                        'desc' => $this->l('Beløbet kunden betaler for leveringen. I bestemmer selv prisen.'),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Cut-off'),
                        'name' => self::CONFIG_CUTOFF,
                        'desc' => $this->l('Klokkeslæt i dansk tid (Europe/Copenhagen). Efter dette tidspunkt, og lørdag og søndag, vises næste hverdagsaften.'),
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Opret pakke ved ordrestatus'),
                        'name' => self::CONFIG_AUTO_STATUS,
                        'options' => array(
                            'query' => $statusOptions,
                            'id' => 'id',
                            'name' => 'name',
                        ),
                        'desc' => $this->l('Pakken oprettes, når ordren når denne status. Standard er Betaling accepteret.'),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Send tracking-mail'),
                        'name' => self::CONFIG_TRACKING_EMAIL,
                        'is_bool' => true,
                        'values' => array(
                            array('id' => 'email_on', 'value' => 1, 'label' => $this->l('Ja')),
                            array('id' => 'email_off', 'value' => 0, 'label' => $this->l('Nej')),
                        ),
                        'desc' => $this->l('Send kunden en mail med trackinglink, når pakken er oprettet.'),
                    ),
                ),
                'submit' => array(
                    'title' => $this->l('Gem'),
                ),
            ),
        );

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitEmakurerConfig';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name
            . '&tab_module=' . $this->tab
            . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = array(
            'fields_value' => array(
                self::CONFIG_API_KEY => '',
                self::CONFIG_API_BASE_URL => Configuration::get(self::CONFIG_API_BASE_URL) ?: EmaKurerApiClient::DEFAULT_BASE_URL,
                self::CONFIG_PRICE => Configuration::get(self::CONFIG_PRICE) ?: EmaKurerPrice::DEFAULT_DKK,
                self::CONFIG_CUTOFF => EmaKurerCutoff::normalize(Configuration::get(self::CONFIG_CUTOFF)),
                self::CONFIG_AUTO_STATUS => (int) Configuration::get(self::CONFIG_AUTO_STATUS),
                self::CONFIG_TRACKING_EMAIL => (int) Configuration::get(self::CONFIG_TRACKING_EMAIL),
            ),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        );

        return $helper->generateForm(array($fieldsForm));
    }

    /**
     * @param Cart  $params
     * @param float $shipping_cost
     *
     * @return float|false
     */
    public function getOrderShippingCost($params, $shipping_cost)
    {
        unset($shipping_cost);

        return $this->getOrderShippingCostExternal($params);
    }

    /**
     * @param Cart $params
     *
     * @return float|false
     */
    public function getOrderShippingCostExternal($params)
    {
        if (!$params instanceof Cart) {
            return false;
        }

        $quote = $this->quoteCart($params);
        if (!$quote['available'] || null === $quote['price']) {
            return false;
        }

        return $this->convertDkkToCartCurrency((float) $quote['price'], $params);
    }

    /**
     * @param Cart $cart
     *
     * @return array{available:bool,price:string|null,label:string,window:string,reason:string}
     */
    protected function quoteCart(Cart $cart)
    {
        $address = new Address((int) $cart->id_address_delivery);
        $countryIso = '';
        $postcode = '';
        if (Validate::isLoadedObject($address)) {
            $country = new Country((int) $address->id_country);
            $countryIso = Validate::isLoadedObject($country) ? (string) $country->iso_code : '';
            $postcode = (string) $address->postcode;
        }

        $now = new DateTimeImmutable('now', new DateTimeZone(EmaKurerCutoff::TIMEZONE));

        return EmaKurerRating::quote(
            $countryIso,
            $postcode,
            Configuration::get(self::CONFIG_PRICE),
            Configuration::get(self::CONFIG_CUTOFF),
            $now,
            (float) $cart->getTotalWeight(),
            Configuration::get(self::CONFIG_API_KEY)
        );
    }

    /**
     * @param float $priceDkk
     * @param Cart  $cart
     *
     * @return float
     */
    protected function convertDkkToCartCurrency($priceDkk, Cart $cart)
    {
        $cartCurrency = new Currency((int) $cart->id_currency);
        $dkkId = (int) Currency::getIdByIsoCode('DKK');
        if ($dkkId > 0 && Validate::isLoadedObject($cartCurrency) && (int) $cartCurrency->id !== $dkkId) {
            return (float) Tools::convertPriceFull($priceDkk, new Currency($dkkId), $cartCurrency);
        }

        return (float) $priceDkk;
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    public function hookDisplayCarrierExtraContent($params)
    {
        $carrierId = 0;
        if (isset($params['carrier']['id'])) {
            $carrierId = (int) $params['carrier']['id'];
        } elseif (isset($params['carrier']->id)) {
            $carrierId = (int) $params['carrier']->id;
        }
        if ($carrierId !== $this->getCurrentCarrierId()) {
            return '';
        }

        $cart = $this->context->cart;
        if (!$cart instanceof Cart) {
            return '';
        }
        $quote = $this->quoteCart($cart);
        if (!$quote['available']) {
            return '';
        }

        $this->context->smarty->assign(array(
            'emakurer_window' => $quote['window'],
            'emakurer_label' => $quote['label'],
            'emakurer_note' => $this->l('Kun tørre pakker. Køle- og frostvarer sendes ikke med EMA Kurer.'),
        ));

        return $this->display(__FILE__, 'views/templates/hook/carrier_extra.tpl');
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return void
     */
    public function hookActionValidateOrder($params)
    {
        if (empty($params['order']) || !$params['order'] instanceof Order) {
            return;
        }
        $order = $params['order'];
        if (!$this->orderUsesCarrier($order)) {
            return;
        }
        $wanted = (int) Configuration::get(self::CONFIG_AUTO_STATUS);
        if ($wanted > 0 && (int) $order->current_state === $wanted) {
            $this->ensureShipmentForOrder((int) $order->id, false);
        }
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return void
     */
    public function hookActionOrderStatusPostUpdate($params)
    {
        $orderId = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        $status = isset($params['newOrderStatus']) ? $params['newOrderStatus'] : null;
        $statusId = is_object($status) && isset($status->id) ? (int) $status->id : 0;
        $wanted = (int) Configuration::get(self::CONFIG_AUTO_STATUS);
        if ($orderId <= 0 || $wanted <= 0 || $statusId !== $wanted) {
            return;
        }
        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order) || !$this->orderUsesCarrier($order)) {
            return;
        }
        $this->ensureShipmentForOrder($orderId, false);
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    public function hookDisplayAdminOrderSide($params)
    {
        return $this->renderAdminOrderPanel($params);
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    public function hookDisplayAdminOrder($params)
    {
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            return '';
        }

        return $this->renderAdminOrderPanel($params);
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    protected function renderAdminOrderPanel($params)
    {
        $orderId = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        if ($orderId <= 0) {
            return '';
        }
        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        $store = new EmaKurerPrestaShopStore();
        $record = $store->find($orderId);
        $uses = $this->orderUsesCarrier($order);
        $tracking = is_array($record) ? trim((string) $record['tracking_number']) : '';
        if (!$uses && '' === $tracking) {
            return '';
        }

        $this->context->smarty->assign(array(
            'emakurer_tracking' => $tracking,
            'emakurer_tracking_url' => is_array($record) ? (string) $record['tracking_url'] : '',
            'emakurer_error' => is_array($record) ? (string) $record['last_error'] : '',
            'emakurer_create_url' => $this->adminModuleLink(array(
                'ema_action' => 'create',
                'id_order' => $orderId,
            )),
            'emakurer_label_url' => $this->adminModuleLink(array(
                'ema_action' => 'label',
                'id_order' => $orderId,
            )),
        ));

        return $this->display(__FILE__, 'views/templates/admin/order.tpl');
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    public function hookDisplayOrderDetail($params)
    {
        return $this->renderCustomerTracking($params);
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    public function hookDisplayOrderConfirmation($params)
    {
        return $this->renderCustomerTracking($params);
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    protected function renderCustomerTracking($params)
    {
        $order = null;
        if (isset($params['order']) && $params['order'] instanceof Order) {
            $order = $params['order'];
        } elseif (isset($params['objOrder']) && $params['objOrder'] instanceof Order) {
            $order = $params['objOrder'];
        }
        if (!$order instanceof Order) {
            return '';
        }
        $record = (new EmaKurerPrestaShopStore())->find((int) $order->id);
        if (!is_array($record) || '' === trim((string) $record['tracking_url'])) {
            return '';
        }

        $created = $order->date_add ? new DateTimeImmutable($order->date_add) : new DateTimeImmutable('now');
        $this->context->smarty->assign(array(
            'emakurer_tracking_url' => (string) $record['tracking_url'],
            'emakurer_sentence' => EmaKurerCutoff::deliverySentence(Configuration::get(self::CONFIG_CUTOFF), $created),
        ));

        return $this->display(__FILE__, 'views/templates/hook/order_tracking.tpl');
    }

    /**
     * @return void
     */
    public function hookActionAdminControllerSetMedia()
    {
        if (isset($this->context->controller)) {
            $this->context->controller->addCSS($this->_path . 'views/css/admin.css');
        }
    }

    /**
     * @param Order $order
     *
     * @return bool
     */
    protected function orderUsesCarrier(Order $order)
    {
        $current = $this->getCurrentCarrierId();
        if ((int) $order->id_carrier === $current) {
            return true;
        }
        $carrier = new Carrier((int) $order->id_carrier);
        $reference = (int) Configuration::get(self::CONFIG_CARRIER_REF);

        return Validate::isLoadedObject($carrier) && $reference > 0 && (int) $carrier->id_reference === $reference;
    }

    /**
     * @param int  $orderId
     * @param bool $manual
     *
     * @return array{ok:bool,duplicate:bool,error:string,parcel:array<string,mixed>|null,record:array<string,mixed>|null}
     */
    public function ensureShipmentForOrder($orderId, $manual = false)
    {
        unset($manual);
        $order = new Order((int) $orderId);
        if (!Validate::isLoadedObject($order)) {
            return array(
                'ok' => false,
                'duplicate' => false,
                'error' => $this->l('Ordren blev ikke fundet.'),
                'parcel' => null,
                'record' => null,
            );
        }

        $fields = $this->fieldsFromOrder($order);
        $service = new EmaKurerShipment($this->apiClient(), new EmaKurerPrestaShopStore());
        $result = $service->ensure((int) $order->id, $fields);
        if ($result['ok'] && is_array($result['parcel'])) {
            $this->attachTrackingToOrder($order, $result['parcel']);
            if (!$result['duplicate']) {
                $this->addOrderMessage($order, sprintf($this->l('EMA Kurer-pakke %s er oprettet.'), $result['parcel']['trackingNumber']));
                $this->maybeSendTrackingEmail($order, $result['parcel']);
            }
        } elseif ('' !== $result['error']) {
            $this->addOrderMessage($order, 'EMA Kurer: ' . $result['error']);
        }

        return $result;
    }

    /**
     * @param Order $order
     *
     * @return array<string,mixed>
     */
    protected function fieldsFromOrder(Order $order)
    {
        $address = new Address((int) $order->id_address_delivery);
        $customer = new Customer((int) $order->id_customer);
        $name = '';
        $street = '';
        $street2 = '';
        $city = '';
        $postcode = '';
        $phone = '';
        $company = '';
        if (Validate::isLoadedObject($address)) {
            $name = trim($address->firstname . ' ' . $address->lastname);
            $street = trim((string) $address->address1);
            $street2 = trim((string) $address->address2);
            $city = trim((string) $address->city);
            $postcode = trim((string) $address->postcode);
            $phone = trim((string) ($address->phone_mobile ?: $address->phone));
            $company = trim((string) $address->company);
        }

        $weight = 0.0;
        $cart = new Cart((int) $order->id_cart);
        if (Validate::isLoadedObject($cart)) {
            $weight = (float) $cart->getTotalWeight();
        }

        return array(
            'orderReference' => EmaKurerPayload::orderReference($order->reference, $order->id),
            'recipientName' => $name,
            'recipientPhone' => $phone,
            'recipientEmail' => Validate::isLoadedObject($customer) ? (string) $customer->email : '',
            'recipientCompany' => $company,
            'deliveryAddress' => $street,
            'deliveryAddress2' => $street2,
            'deliveryCity' => $city,
            'deliveryPostal' => $postcode,
            'weightKg' => $weight,
            'labelUrl' => $this->adminModuleLink(array(
                'ema_action' => 'label',
                'id_order' => (int) $order->id,
            )),
        );
    }

    /**
     * @param Order               $order
     * @param array<string,mixed> $parcel
     *
     * @return void
     */
    protected function attachTrackingToOrder(Order $order, array $parcel)
    {
        $tracking = trim((string) $parcel['trackingNumber']);
        if ('' === $tracking) {
            return;
        }
        $order->shipping_number = $tracking;
        $order->update();

        $idOrderCarrier = (int) $order->getIdOrderCarrier();
        if ($idOrderCarrier > 0) {
            $orderCarrier = new OrderCarrier($idOrderCarrier);
            if (Validate::isLoadedObject($orderCarrier)) {
                $orderCarrier->tracking_number = $tracking;
                $orderCarrier->update();
            }
        }
    }

    /**
     * @param Order  $order
     * @param string $message
     *
     * @return void
     */
    protected function addOrderMessage(Order $order, $message)
    {
        $history = new Message();
        $history->id_order = (int) $order->id;
        $history->message = $message;
        $history->private = 1;
        $history->add();
    }

    /**
     * @param Order               $order
     * @param array<string,mixed> $parcel
     *
     * @return void
     */
    protected function maybeSendTrackingEmail(Order $order, array $parcel)
    {
        if (!(int) Configuration::get(self::CONFIG_TRACKING_EMAIL)) {
            return;
        }
        $customer = new Customer((int) $order->id_customer);
        if (!Validate::isLoadedObject($customer) || !Validate::isEmail($customer->email)) {
            return;
        }
        $url = isset($parcel['trackingUrl']) ? (string) $parcel['trackingUrl'] : '';
        if ('' === $url) {
            return;
        }
        $created = $order->date_add ? new DateTimeImmutable($order->date_add) : new DateTimeImmutable('now');
        Mail::Send(
            (int) $order->id_lang,
            'emakurer_tracking',
            $this->l('Din EMA Kurer-levering'),
            array(
                '{firstname}' => $customer->firstname,
                '{lastname}' => $customer->lastname,
                '{order_name}' => $order->reference,
                '{tracking_number}' => (string) $parcel['trackingNumber'],
                '{tracking_url}' => $url,
                '{delivery_sentence}' => EmaKurerCutoff::deliverySentence(Configuration::get(self::CONFIG_CUTOFF), $created),
                '{shop_name}' => Configuration::get('PS_SHOP_NAME'),
            ),
            $customer->email,
            $customer->firstname . ' ' . $customer->lastname,
            null,
            null,
            null,
            null,
            dirname(__FILE__) . '/mails/'
        );
    }

    /**
     * @param int $orderId
     *
     * @return void
     */
    protected function downloadLabel($orderId)
    {
        $record = (new EmaKurerPrestaShopStore())->find((int) $orderId);
        $tracking = is_array($record) ? trim((string) $record['tracking_number']) : '';
        if ('' === $tracking) {
            die($this->l('Ordren har endnu ikke en EMA Kurer-pakke.'));
        }
        $label = $this->apiClient()->label($tracking, 'pdf');
        if (!$label['ok']) {
            die('' !== $label['error'] ? $label['error'] : $this->l('Label kunne ikke hentes.'));
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="ema-kurer-' . preg_replace('/[^A-Z0-9]/', '', $tracking) . '.pdf"');
        echo $label['body'];
        exit;
    }

    /**
     * @return EmaKurerApiClient
     */
    protected function apiClient()
    {
        return new EmaKurerApiClient(
            (string) Configuration::get(self::CONFIG_API_KEY),
            (string) Configuration::get(self::CONFIG_API_BASE_URL)
        );
    }

    /**
     * @param array<string,mixed> $params
     *
     * @return string
     */
    protected function adminModuleLink(array $params)
    {
        $params['configure'] = $this->name;
        $params['module_name'] = $this->name;

        return $this->context->link->getAdminLink('AdminModules', true, array(), $params);
    }
}
