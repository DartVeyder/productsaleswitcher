<?php
/**
 * Override of Product class for ProductSaleSwitcher module
 */
class Product extends ProductCore
{
    /**
     * Override priceCalculation to substitute customer group
     * based on active_sale status
     */
    public static function priceCalculation(
        $id_shop,
        $id_product,
        $id_product_attribute,
        $id_country,
        $id_state,
        $zipcode,
        $id_currency,
        $id_group,
        $quantity,
        $use_tax,
        $decimals,
        $only_reduc,
        $use_reduc,
        $with_ecotax,
        &$specific_price,
        $use_group_reduction,
        $id_customer = 0,
        $use_customer_price = true,
        $id_cart = 0,
        $real_quantity = 0,
        $id_customization = 0
    ) {
        static $active_sales = [];
        
        if ($id_product && !isset($active_sales[$id_product])) {
            $active_sales[$id_product] = Db::getInstance()->getValue('SELECT active_sale FROM `' . _DB_PREFIX_ . 'product_sale_switcher` WHERE id_product = ' . (int)$id_product);
        }
        
        $active_sale = isset($active_sales[$id_product]) && $active_sales[$id_product] ? $active_sales[$id_product] : 'none';

        if ($active_sale === 'sale1') {
            $id_group_sale = (int)Configuration::get('MYMODULE_GROUP_SALE1');
            if (!$id_group_sale) {
                // Fallback lookup
                $id_group_sale = (int)Db::getInstance()->getValue("SELECT id_group FROM `" . _DB_PREFIX_ . "group_lang` WHERE name = 'Службова_Сейл_1'");
            }
            if ($id_group_sale) {
                $id_group = $id_group_sale;
                $specific_price = null;
            }
        } elseif ($active_sale === 'sale2') {
            $id_group_sale = (int)Configuration::get('MYMODULE_GROUP_SALE2');
            if (!$id_group_sale) {
                $id_group_sale = (int)Db::getInstance()->getValue("SELECT id_group FROM `" . _DB_PREFIX_ . "group_lang` WHERE name = 'Службова_Сейл_2'");
            }
            if ($id_group_sale) {
                $id_group = $id_group_sale;
                $specific_price = null;
            }
        }

        return parent::priceCalculation(
            $id_shop,
            $id_product,
            $id_product_attribute,
            $id_country,
            $id_state,
            $zipcode,
            $id_currency,
            $id_group,
            $quantity,
            $use_tax,
            $decimals,
            $only_reduc,
            $use_reduc,
            $with_ecotax,
            $specific_price,
            $use_group_reduction,
            $id_customer,
            $use_customer_price,
            $id_cart,
            $real_quantity,
            $id_customization
        );
    }
}
