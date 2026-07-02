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
        static $custom_sales_config = null;
        
        if ($custom_sales_config === null) {
            $sales = json_decode(Configuration::get('MYMODULE_CUSTOM_SALES'), true);
            $custom_sales_config = is_array($sales) ? $sales : [];
        }

        if ($id_product && !isset($active_sales[$id_product])) {
            $active_sales[$id_product] = Db::getInstance()->getValue('SELECT active_sale FROM `' . _DB_PREFIX_ . 'product_sale_switcher` WHERE id_product = ' . (int)$id_product);
        }
        
        $active_sale = isset($active_sales[$id_product]) && $active_sales[$id_product] ? $active_sales[$id_product] : 'none';

        if ($active_sale !== 'none') {
            foreach ($custom_sales_config as $sale) {
                if ($sale['id'] === $active_sale) {
                    $id_group = (int)$sale['id_group'];
                    $specific_price = null;
                    break;
                }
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
