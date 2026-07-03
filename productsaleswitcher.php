<?php
/**
 * 2007-2023 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 *  @author    PrestaShop SA <contact@prestashop.com>
 *  @copyright 2007-2023 PrestaShop SA
 *  @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *  International Registered Trademark & Property of PrestaShop SA
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

class ProductSaleSwitcher extends Module
{
    public function __construct()
    {
        $this->name = 'productsaleswitcher';
        $this->tab = 'pricing_promotion';
        $this->version = '1.1.0';
        $this->author = 'MDS';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Sale Switcher');
        $this->description = $this->l('Allows choosing between base price and dynamically added sales.');

        $this->ps_versions_compliancy = array('min' => '1.7.7.0', 'max' => _PS_VERSION_);
    }

    public function install()
    {
        if (
            !parent::install() ||
            !$this->installDb() ||
            !$this->installCustomerGroups() ||
            !$this->registerHook('displayAdminProductsPriceStepBottom')
        ) {
            return false;
        }

        return true;
    }

    public function uninstall()
    {
        if (
            !parent::uninstall() ||
            !$this->uninstallDb() ||
            !$this->uninstallCustomerGroups()
        ) {
            return false;
        }

        return true;
    }

    private function installDb()
    {
        $sql = "CREATE TABLE IF NOT EXISTS `" . _DB_PREFIX_ . "product_sale_switcher` (
            `id_product` INT(10) UNSIGNED NOT NULL,
            `active_sale` VARCHAR(50) NOT NULL DEFAULT 'none',
            PRIMARY KEY (`id_product`)
        ) ENGINE=" . _MYSQL_ENGINE_ . " DEFAULT CHARSET=utf8;";

        return Db::getInstance()->execute($sql);
    }

    private function uninstallDb()
    {
        $sql = "DROP TABLE IF EXISTS `" . _DB_PREFIX_ . "product_sale_switcher`;";
        return Db::getInstance()->execute($sql);
    }

    private function installCustomerGroups()
    {
        $sales = [];
        $sale1_group = $this->createCustomerGroup('Службова_Сейл_1');
        if ($sale1_group) {
            $sales[] = ['id' => 'sale1', 'name' => 'Сейл 1', 'id_group' => (int)$sale1_group->id];
        }

        $sale2_group = $this->createCustomerGroup('Службова_Сейл_2');
        if ($sale2_group) {
            $sales[] = ['id' => 'sale2', 'name' => 'Сейл 2', 'id_group' => (int)$sale2_group->id];
        }

        Configuration::updateValue('MYMODULE_CUSTOM_SALES', json_encode($sales));
        return true;
    }

    private function uninstallCustomerGroups()
    {
        $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
        if (is_array($sales)) {
            foreach ($sales as $sale) {
                $group = new Group((int)$sale['id_group']);
                if (Validate::isLoadedObject($group)) {
                    $group->delete();
                }
            }
        }
        Configuration::deleteByName('MYMODULE_CUSTOM_SALES');
        return true;
    }

    private function createCustomerGroup($name)
    {
        $group = new Group();
        foreach (Language::getLanguages(true) as $lang) {
            $group->name[$lang['id_lang']] = $name;
        }
        $group->price_display_method = PS_TAX_INC;
        $group->show_prices = 1;

        if ($group->add()) {
            return $group;
        }

        return false;
    }

    public function hookDisplayAdminProductsPriceStepBottom($params)
    {
        $id_product = (int) $params['id_product'];
        $currentValue = 'none';

        if ($id_product) {
            $sql = new DbQuery();
            $sql->select('active_sale');
            $sql->from('product_sale_switcher');
            $sql->where('id_product = ' . (int) $id_product);
            $result = Db::getInstance()->getValue($sql);
            if ($result) {
                $currentValue = $result;
            }
        }

        $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
        if (!is_array($sales)) $sales = [];

        $optionsHtml = '<option value="none" ' . ($currentValue == 'none' ? 'selected' : '') . '>' . $this->l('Без знижки (Базова ціна)') . '</option>';
        foreach ($sales as $sale) {
            $selected = ($currentValue == $sale['id']) ? 'selected' : '';
            $optionsHtml .= '<option value="' . pSQL($sale['id']) . '" ' . $selected . '>' . pSQL($sale['name']) . '</option>';
        }

        $ajaxUrl = $this->_path . 'ajax.php';

        $html = '<div class="col-md-12 mt-3">
            <h2>' . $this->l('Активна акційна ціна (Сейл)') . '</h2>
            <div class="form-group">
                <select id="productsaleswitcher_select" name="product[active_sale]" class="custom-select" style="max-width: 300px;">
                    ' . $optionsHtml . '
                </select>
                <small class="form-text text-muted">' . $this->l('Зміни зберігаються автоматично при виборі.') . '</small>
            </div>
        </div>
        <script>
            $(document).ready(function() {
                $("#productsaleswitcher_select").on("change", function() {
                    var active_sale = $(this).val();
                    var id_product = ' . (int) $id_product . ';
                    
                    $.ajax({
                        url: "' . $ajaxUrl . '",
                        type: "POST",
                        dataType: "json",
                        data: {
                            ajax: true,
                            id_product: id_product,
                            active_sale: active_sale
                        },
                        success: function(response) {
                            if (response.success) {
                                $.growl.notice({ title: "Успіх", message: "Акційну ціну оновлено" });
                            } else {
                                $.growl.error({ title: "Помилка", message: response.error || "Не вдалося зберегти" });
                            }
                        },
                        error: function() {
                            $.growl.error({ title: "Помилка", message: "Помилка запиту до сервера" });
                        }
                    });
                });
            });
        </script>';

        return $html;
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitAddCustomSale')) {
            $newSaleName = trim(Tools::getValue('NEW_SALE_NAME'));
            if (!empty($newSaleName)) {
                $groupName = 'Службова_' . str_replace(' ', '_', $newSaleName);
                $group = $this->createCustomerGroup($groupName);
                if ($group) {
                    $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
                    if (!is_array($sales)) $sales = [];
                    $newId = 'sale_' . time();
                    $sales[] = ['id' => $newId, 'name' => $newSaleName, 'id_group' => (int)$group->id];
                    Configuration::updateValue('MYMODULE_CUSTOM_SALES', json_encode($sales));
                    $output .= $this->displayConfirmation($this->l('Новий Сейл успішно створено.'));
                } else {
                    $output .= $this->displayError($this->l('Помилка при створенні групи клієнтів.'));
                }
            } else {
                $output .= $this->displayError($this->l('Назва Сейлу не може бути порожньою.'));
            }
        }

        if (Tools::isSubmit('submitDeleteCustomSale')) {
            $saleIdToDelete = Tools::getValue('DELETE_SALE_ID');
            if ($saleIdToDelete && $saleIdToDelete !== 'none') {
                $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
                $newSales = [];
                $deleted = false;
                if (is_array($sales)) {
                    foreach ($sales as $sale) {
                        if ($sale['id'] === $saleIdToDelete) {
                            $group = new Group((int)$sale['id_group']);
                            if (Validate::isLoadedObject($group)) {
                                $group->delete();
                            }
                            Db::getInstance()->execute("UPDATE `" . _DB_PREFIX_ . "product_sale_switcher` SET `active_sale` = 'none' WHERE `active_sale` = '" . pSQL($saleIdToDelete) . "'");
                            $deleted = true;
                        } else {
                            $newSales[] = $sale;
                        }
                    }
                }
                if ($deleted) {
                    Configuration::updateValue('MYMODULE_CUSTOM_SALES', json_encode($newSales));
                    $output .= $this->displayConfirmation($this->l('Сейл успішно видалено.'));
                }
            }
        }

        if (Tools::isSubmit('submitProductSaleSwitcher')) {
            $global_sale = pSQL(Tools::getValue('GLOBAL_ACTIVE_SALE'));

            $sql = "INSERT INTO `" . _DB_PREFIX_ . "product_sale_switcher` (`id_product`, `active_sale`)
                    SELECT `id_product`, '" . $global_sale . "' FROM `" . _DB_PREFIX_ . "product`
                    ON DUPLICATE KEY UPDATE `active_sale` = '" . $global_sale . "'";

            if (Db::getInstance()->execute($sql)) {
                Configuration::updateValue('GLOBAL_ACTIVE_SALE', $global_sale);
                $output .= $this->displayConfirmation($this->l('Статус успішно застосовано до всіх товарів.'));
            } else {
                $output .= $this->displayError($this->l('Помилка під час оновлення бази даних.'));
            }
        }

        return $output . $this->renderAddSaleForm() . $this->renderDeleteSaleForm() . $this->renderForm() . $this->renderProductsList();
    }

    public function renderAddSaleForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Додати новий Сейл (Акцію)'),
                    'icon' => 'icon-plus',
                ],
                'input' => [
                    [
                        'type' => 'text',
                        'label' => $this->l('Назва Сейлу'),
                        'name' => 'NEW_SALE_NAME',
                        'desc' => $this->l('Введіть назву, наприклад "Black Friday" або "Новорічний Сейл". Це автоматично створить групу клієнтів.'),
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Створити'),
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitAddCustomSale';

        return $helper->generateForm([$fields_form]);
    }

    public function renderDeleteSaleForm()
    {
        $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
        if (!is_array($sales) || empty($sales)) {
            return '';
        }

        $options = [];
        foreach ($sales as $sale) {
            $options[] = ['id' => $sale['id'], 'name' => $sale['name']];
        }

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Видалити Сейл'),
                    'icon' => 'icon-trash',
                ],
                'input' => [
                    [
                        'type' => 'select',
                        'label' => $this->l('Виберіть Сейл для видалення'),
                        'name' => 'DELETE_SALE_ID',
                        'desc' => $this->l('Увага: видалення Сейлу також видалить його групу клієнтів. Всі товари, яким був призначений цей Сейл, повернуться до базової ціни.'),
                        'options' => [
                            'query' => $options,
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Видалити'),
                    'icon' => 'process-icon-delete',
                    'class' => 'btn btn-danger pull-right',
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitDeleteCustomSale';

        return $helper->generateForm([$fields_form]);
    }

    public function renderForm()
    {
        $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
        if (!is_array($sales)) $sales = [];

        $options = [['id' => 'none', 'name' => $this->l('Без знижки (Базова ціна)')]];
        foreach ($sales as $sale) {
            $options[] = ['id' => $sale['id'], 'name' => $sale['name']];
        }

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Масове управління цінами'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'select',
                        'label' => $this->l('Застосувати статус до всіх товарів'),
                        'name' => 'GLOBAL_ACTIVE_SALE',
                        'desc' => $this->l('Увага: це оновлення відразу перезапише статус для ВСІХ товарів у базі даних.'),
                        'options' => [
                            'query' => $options,
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Застосувати до всіх'),
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitProductSaleSwitcher';
        $helper->fields_value['GLOBAL_ACTIVE_SALE'] = Configuration::get('GLOBAL_ACTIVE_SALE') ?: 'none';

        return $helper->generateForm([$fields_form]);
    }

    public function renderProductsList()
    {
        $id_lang = (int) $this->context->language->id;

        $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
        if (!is_array($sales) || empty($sales)) {
            return '<div class="panel"><h3><i class="icon-list-ul"></i> ' . $this->l('Список товарів з акційними цінами') . '</h3>
            <p>' . $this->l('Сейли ще не створені. Додайте новий Сейл вище.') . '</p></div>';
        }

        $salesById = [];
        $groupIds = [];
        foreach ($sales as $sale) {
            $salesById[$sale['id']] = $sale;
            $groupIds[] = (int)$sale['id_group'];
        }

        $groupIdsStr = implode(',', $groupIds);

        $sql = "SELECT p.id_product, IFNULL(pss.active_sale, 'none') as active_sale, pl.name
                FROM `" . _DB_PREFIX_ . "product` p
                INNER JOIN `" . _DB_PREFIX_ . "specific_price` sp ON p.id_product = sp.id_product
                LEFT JOIN `" . _DB_PREFIX_ . "product_sale_switcher` pss ON p.id_product = pss.id_product
                LEFT JOIN `" . _DB_PREFIX_ . "product_lang` pl ON (p.id_product = pl.id_product AND pl.id_lang = " . (int) $id_lang . ")
                WHERE sp.id_group IN (" . $groupIdsStr . ")
                GROUP BY p.id_product
                ORDER BY p.id_product DESC";

        $products = Db::getInstance()->executeS($sql);

        if (!$products || empty($products)) {
            return '<div class="panel"><h3><i class="icon-list-ul"></i> ' . $this->l('Список товарів з акційними цінами') . '</h3>
            <p>' . $this->l('Наразі немає товарів з налаштованою знижкою (Специфічною ціною) для будь-якого Сейлу.') . '</p></div>';
        }

        $optionsHtml = '<option value="none">' . $this->l('Вимкнено') . '</option>';
        foreach ($sales as $saleOption) {
            $optionsHtml .= '<option value="' . pSQL($saleOption['id']) . '">' . pSQL($saleOption['name']) . '</option>';
        }

        $html = '<div class="panel">
            <h3><i class="icon-list-ul"></i> ' . $this->l('Список товарів з акційними цінами') . ' <span class="badge">' . count($products) . '</span></h3>
            
            <div class="row" style="margin-bottom: 15px;">
                <div class="col-lg-12">
                    <div class="form-inline">
                        <label style="margin-right: 10px;">' . $this->l('Масова дія:') . '</label>
                        <select id="bulk-sale-select" class="custom-select" style="max-width: 200px; display: inline-block; margin-right: 10px;">
                            ' . $optionsHtml . '
                        </select>
                        <button type="button" class="btn btn-primary" id="btn-bulk-apply"><i class="icon-check"></i> ' . $this->l('Застосувати до обраних') . '</button>
                    </div>
                </div>
            </div>

            <table class="table">
                <thead>
                    <tr>
                        <th class="fixed-width-xs text-center"><input type="checkbox" id="bulk-select-all" /></th>
                        <th class="fixed-width-xs text-center">ID</th>
                        <th>' . $this->l('Назва товару') . '</th>
                        <th class="text-center">' . $this->l('Базова ціна') . '</th>
                        <th class="fixed-width-md text-center">' . $this->l('Поточний статус') . '</th>
                        <th class="text-center">' . $this->l('Акційна ціна') . '</th>
                        <th class="fixed-width-sm text-center">' . $this->l('Дія') . '</th>
                    </tr>
                </thead>
                <tbody>';

        foreach ($products as $p) {
            $basePrice = Product::getPriceStatic((int) $p['id_product'], true, null, 6, null, false, false);
            $activeSaleId = $p['active_sale'];
            
            $optionsHtml = '<option value="none" ' . ($activeSaleId == 'none' ? 'selected' : '') . '>Вимкнено</option>';
            foreach ($sales as $saleOption) {
                $optionsHtml .= '<option value="' . pSQL($saleOption['id']) . '" ' . ($activeSaleId == $saleOption['id'] ? 'selected' : '') . '>' . pSQL($saleOption['name']) . '</option>';
            }
            $statusSelect = '<select class="custom-select product-sale-select" data-id-product="' . (int)$p['id_product'] . '" style="width: auto; display: inline-block;">' . $optionsHtml . '</select>';
            
            $sql_sps = "SELECT id_group, price, reduction, reduction_type 
                        FROM `" . _DB_PREFIX_ . "specific_price` 
                        WHERE id_product = " . (int)$p['id_product'] . " 
                        AND id_group IN (" . $groupIdsStr . ")";
            $sps = Db::getInstance()->executeS($sql_sps);

            $saleHtml = '';

            if ($sps && is_array($sps)) {
                foreach ($sps as $sp) {
                    $saleName = 'Невідомо';
                    foreach ($sales as $s) {
                        if ((int)$s['id_group'] === (int)$sp['id_group']) {
                            $saleName = $s['name'];
                            break;
                        }
                    }

                    $finalPrice = $basePrice;
                    $discountText = '';
                    if ($sp['price'] > 0) {
                        $finalPrice = $sp['price'];
                        $discountText = 'Фікс: ' . Tools::displayPrice($sp['price']);
                    } elseif ($sp['reduction_type'] == 'amount' && $sp['reduction'] > 0) {
                        $finalPrice = $basePrice - $sp['reduction'];
                        $discountText = '-' . Tools::displayPrice($sp['reduction']);
                    } elseif ($sp['reduction_type'] == 'percentage' && $sp['reduction'] > 0) {
                        $finalPrice = $basePrice * (1 - $sp['reduction']);
                        $discountText = '-' . ($sp['reduction'] * 100) . '%';
                    }

                    $saleHtml .= '<div style="margin-bottom: 5px; font-size:13px;">';
                    $saleHtml .= '<b>' . pSQL($saleName) . ':</b> ';
                    if ($discountText !== '') {
                        $saleHtml .= '<span class="text-danger">' . $discountText . '</span> ';
                    }
                    $saleHtml .= '<b class="text-success">' . Tools::displayPrice($finalPrice) . '</b>';
                    $saleHtml .= '</div>';
                }
            }

            if (empty($saleHtml)) {
                $saleHtml = '<span class="text-muted">-</span>';
            }

            $editLink = $this->context->link->getAdminLink('AdminProducts', true, ['id_product' => $p['id_product'], 'updateproduct' => 1]);
            $previewLink = $this->context->link->getProductLink((int) $p['id_product']);

            $html .= '<tr>
                <td class="text-center"><input type="checkbox" class="bulk-select-item" value="' . (int) $p['id_product'] . '" /></td>
                <td class="text-center">' . (int) $p['id_product'] . '</td>
                <td>' . pSQL($p['name']) . '</td>
                <td class="text-center"><del class="text-muted">' . Tools::displayPrice($basePrice) . '</del></td>
                <td class="text-center">' . $statusSelect . '</td>
                <td class="text-center">' . $saleHtml . '</td>
                <td class="text-center">
                    <div class="btn-group-action">
                        <div class="btn-group">
                            <a href="' . $previewLink . '" class="btn btn-default" target="_blank" title="' . $this->l('Переглянути на сайті') . '">
                                <i class="icon-eye"></i> ' . $this->l('На сайті') . '
                            </a>
                            <a href="' . $editLink . '" class="btn btn-default" target="_blank" title="' . $this->l('Редагувати') . '">
                                <i class="icon-edit"></i> ' . $this->l('Редагувати') . '
                            </a>
                        </div>
                    </div>
                </td>
            </tr>';
        }

        $html .= '</tbody></table></div>';

        $ajaxUrl = $this->_path . 'ajax.php';
        $html .= '<script>
            $(document).ready(function() {
                $(".product-sale-select").on("change", function() {
                    var active_sale = $(this).val();
                    var id_product = $(this).data("id-product");
                    
                    $.ajax({
                        url: "' . $ajaxUrl . '",
                        type: "POST",
                        dataType: "json",
                        data: {
                            ajax: true,
                            id_product: id_product,
                            active_sale: active_sale
                        },
                        success: function(response) {
                            if (response.success) {
                                $.growl.notice({ title: "Успіх", message: "Статус оновлено для товару #" + id_product });
                            } else {
                                $.growl.error({ title: "Помилка", message: response.error || "Не вдалося зберегти" });
                            }
                        },
                        error: function() {
                            $.growl.error({ title: "Помилка", message: "Помилка запиту до сервера" });
                        }
                    });
                });

                $("#bulk-select-all").on("change", function() {
                    $(".bulk-select-item").prop("checked", $(this).prop("checked"));
                });

                $("#btn-bulk-apply").on("click", function() {
                    var selectedIds = [];
                    $(".bulk-select-item:checked").each(function() {
                        selectedIds.push($(this).val());
                    });
                    
                    if (selectedIds.length === 0) {
                        $.growl.warning({ title: "Увага", message: "Виберіть хоча б один товар" });
                        return;
                    }
                    
                    var active_sale = $("#bulk-sale-select").val();
                    
                    $.ajax({
                        url: "' . $ajaxUrl . '",
                        type: "POST",
                        dataType: "json",
                        data: {
                            ajax: true,
                            id_products: selectedIds,
                            active_sale: active_sale
                        },
                        success: function(response) {
                            if (response.success) {
                                $.growl.notice({ title: "Успіх", message: "Статус успішно оновлено для обраних товарів" });
                                $.each(selectedIds, function(index, id) {
                                    $(".product-sale-select[data-id-product=\'" + id + "\']").val(active_sale);
                                });
                            } else {
                                $.growl.error({ title: "Помилка", message: response.error || "Не вдалося зберегти" });
                            }
                        },
                        error: function() {
                            $.growl.error({ title: "Помилка", message: "Помилка запиту до сервера" });
                        }
                    });
                });
            });
        </script>';

        return $html;
    }
}
