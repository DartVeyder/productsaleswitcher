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
        $this->version = '1.0.0';
        $this->author = 'MDS';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Sale Switcher');
        $this->description = $this->l('Allows choosing between normal price, Sale 1, and Sale 2 for products.');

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

    /**
     * Creates the custom database table
     */
    private function installDb()
    {
        $sql = "CREATE TABLE IF NOT EXISTS `" . _DB_PREFIX_ . "product_sale_switcher` (
            `id_product` INT(10) UNSIGNED NOT NULL,
            `active_sale` VARCHAR(20) NOT NULL DEFAULT 'none',
            PRIMARY KEY (`id_product`)
        ) ENGINE=" . _MYSQL_ENGINE_ . " DEFAULT CHARSET=utf8;";

        return Db::getInstance()->execute($sql);
    }

    /**
     * Drops the custom database table
     */
    private function uninstallDb()
    {
        $sql = "DROP TABLE IF EXISTS `" . _DB_PREFIX_ . "product_sale_switcher`;";
        return Db::getInstance()->execute($sql);
    }

    /**
     * Creates hidden customer groups for Sale 1 and Sale 2
     */
    private function installCustomerGroups()
    {
        $sale1_group = $this->createCustomerGroup('Службова_Сейл_1');
        if ($sale1_group) {
            Configuration::updateValue('MYMODULE_GROUP_SALE1', (int) $sale1_group->id);
        } else {
            return false;
        }

        $sale2_group = $this->createCustomerGroup('Службова_Сейл_2');
        if ($sale2_group) {
            Configuration::updateValue('MYMODULE_GROUP_SALE2', (int) $sale2_group->id);
        } else {
            return false;
        }

        return true;
    }

    /**
     * Deletes the hidden customer groups and configurations
     */
    private function uninstallCustomerGroups()
    {
        $id_group_1 = (int) Configuration::get('MYMODULE_GROUP_SALE1');
        if ($id_group_1) {
            $group1 = new Group($id_group_1);
            if (Validate::isLoadedObject($group1)) {
                $group1->delete();
            }
        }
        Configuration::deleteByName('MYMODULE_GROUP_SALE1');

        $id_group_2 = (int) Configuration::get('MYMODULE_GROUP_SALE2');
        if ($id_group_2) {
            $group2 = new Group($id_group_2);
            if (Validate::isLoadedObject($group2)) {
                $group2->delete();
            }
        }
        Configuration::deleteByName('MYMODULE_GROUP_SALE2');

        return true;
    }

    /**
     * Helper to create a hidden customer group
     */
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

    /**
     * Render the field in the Pricing tab
     */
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

        $ajaxUrl = $this->_path . 'ajax.php';

        $html = '<div class="col-md-12 mt-3">
            <h2>' . $this->l('Активна акційна ціна (Сейл)') . '</h2>
            <div class="form-group">
                <select id="productsaleswitcher_select" name="product[active_sale]" class="custom-select" style="max-width: 300px;">
                    <option value="none" ' . ($currentValue == 'none' ? 'selected' : '') . '>' . $this->l('Без знижки (Базова ціна)') . '</option>
                    <option value="sale1" ' . ($currentValue == 'sale1' ? 'selected' : '') . '>' . $this->l('Активувати Сейл 1') . '</option>
                    <option value="sale2" ' . ($currentValue == 'sale2' ? 'selected' : '') . '>' . $this->l('Активувати Сейл 2') . '</option>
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

    /**
     * Module configuration page
     */
    public function getContent()
    {
        $output = '';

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

        return $output . $this->renderForm() . $this->renderProductsList();
    }

    /**
     * Render the configuration form
     */
    public function renderForm()
    {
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
                            'query' => [
                                ['id' => 'none', 'name' => $this->l('Без знижки (Базова ціна)')],
                                ['id' => 'sale1', 'name' => $this->l('Активувати Сейл 1')],
                                ['id' => 'sale2', 'name' => $this->l('Активувати Сейл 2')],
                            ],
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
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') ? Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') : 0;

        $helper->submit_action = 'submitProductSaleSwitcher';
        $helper->fields_value['GLOBAL_ACTIVE_SALE'] = Configuration::get('GLOBAL_ACTIVE_SALE') ?: 'none';

        return $helper->generateForm([$fields_form]);
    }

    /**
     * Render the list of products with active sales
     */
    public function renderProductsList()
    {
        $id_lang = (int) $this->context->language->id;
        $id_group_sale1 = (int) Configuration::get('MYMODULE_GROUP_SALE1');
        $id_group_sale2 = (int) Configuration::get('MYMODULE_GROUP_SALE2');

        $sql = "SELECT p.id_product, IFNULL(pss.active_sale, 'none') AS active_sale, pl.name, 
                       sp1.price AS sp1_price, sp1.reduction AS sp1_reduction, sp1.reduction_type AS sp1_reduction_type,
                       sp2.price AS sp2_price, sp2.reduction AS sp2_reduction, sp2.reduction_type AS sp2_reduction_type
                FROM `" . _DB_PREFIX_ . "product` p
                LEFT JOIN `" . _DB_PREFIX_ . "product_sale_switcher` pss ON p.id_product = pss.id_product
                LEFT JOIN `" . _DB_PREFIX_ . "product_lang` pl ON (p.id_product = pl.id_product AND pl.id_lang = " . (int) $id_lang . ")
                LEFT JOIN `" . _DB_PREFIX_ . "specific_price` sp1 ON (p.id_product = sp1.id_product AND sp1.id_group = " . (int) $id_group_sale1 . ")
                LEFT JOIN `" . _DB_PREFIX_ . "specific_price` sp2 ON (p.id_product = sp2.id_product AND sp2.id_group = " . (int) $id_group_sale2 . ")
                WHERE sp1.id_specific_price IS NOT NULL OR sp2.id_specific_price IS NOT NULL
                GROUP BY p.id_product
                ORDER BY p.id_product DESC";

        $products = Db::getInstance()->executeS($sql);

        if (!$products || empty($products)) {
            return '<div class="panel"><h3><i class="icon-list-ul"></i> ' . $this->l('Список товарів з активними знижками') . '</h3>
            <p>' . $this->l('Наразі немає товарів з активними статусами "Сейл 1" або "Сейл 2".') . '</p></div>';
        }

        $html = '<div class="panel">
            <h3><i class="icon-list-ul"></i> ' . $this->l('Список товарів з активними знижками') . ' <span class="badge">' . count($products) . '</span></h3>
            <table class="table">
                <thead>
                    <tr>
                        <th class="fixed-width-xs text-center">ID</th>
                        <th>' . $this->l('Назва товару') . '</th>
                        <th class="text-center">' . $this->l('Повна ціна') . '</th>
                        <th class="text-center">' . $this->l('Знижка (Сейл 1)') . '</th>
                        <th class="text-center">' . $this->l('Знижка (Сейл 2)') . '</th>
                        <th class="fixed-width-md text-center">' . $this->l('Поточний статус') . '</th>
                        <th class="fixed-width-sm text-center">' . $this->l('Дія') . '</th>
                    </tr>
                </thead>
                <tbody>';

        $formatSale = function ($sp_price, $reduction_type, $reduction, $basePrice) {
            if ($sp_price === null && $reduction === null) {
                return '<span class="text-muted">-</span>';
            }
            $finalPrice = $basePrice;
            $discountText = '';

            if ($sp_price > 0) {
                $finalPrice = $sp_price;
                $discountText = 'Фікс: ' . Tools::displayPrice($sp_price);
            } elseif ($reduction_type == 'amount' && $reduction > 0) {
                $finalPrice = $basePrice - $reduction;
                $discountText = '-' . Tools::displayPrice($reduction);
            } elseif ($reduction_type == 'percentage' && $reduction > 0) {
                $finalPrice = $basePrice * (1 - $reduction);
                $discountText = '-' . ($reduction * 100) . '%';
            } else {
                return '<span class="text-muted">-</span>';
            }

            return '<span class="text-danger"><b>' . $discountText . '</b></span><br><b class="text-success" style="font-size:14px;">' . Tools::displayPrice($finalPrice) . '</b>';
        };

        foreach ($products as $p) {
            $statusLabel = '<span class="label label-default" style="font-size:12px;padding:4px 8px;">Вимкнено</span>';
            if ($p['active_sale'] == 'sale1') {
                $statusLabel = '<span class="label label-success" style="font-size:12px;padding:4px 8px;">Сейл 1</span>';
            } elseif ($p['active_sale'] == 'sale2') {
                $statusLabel = '<span class="label label-warning" style="font-size:12px;padding:4px 8px;">Сейл 2</span>';
            }

            $basePrice = Product::getPriceStatic((int) $p['id_product'], true, null, 6, null, false, false);

            $sale1_html = $formatSale($p['sp1_price'], $p['sp1_reduction_type'], $p['sp1_reduction'], $basePrice);
            $sale2_html = $formatSale($p['sp2_price'], $p['sp2_reduction_type'], $p['sp2_reduction'], $basePrice);

            $editLink = $this->context->link->getAdminLink('AdminProducts', true, ['id_product' => $p['id_product'], 'updateproduct' => 1]);

            $html .= '<tr>
                <td class="text-center">' . (int) $p['id_product'] . '</td>
                <td>' . pSQL($p['name']) . '</td>
                <td class="text-center"><del class="text-muted">' . Tools::displayPrice($basePrice) . '</del></td>
                <td class="text-center">' . $sale1_html . '</td>
                <td class="text-center">' . $sale2_html . '</td>
                <td class="text-center">' . $statusLabel . '</td>
                <td class="text-center">
                    <a href="' . $editLink . '" class="btn btn-default" target="_blank">
                        <i class="icon-edit"></i> ' . $this->l('Редагувати') . '
                    </a>
                </td>
            </tr>';
        }

        $html .= '</tbody></table></div>';

        return $html;
    }
}
