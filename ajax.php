<?php
require_once dirname(__FILE__) . '/../../config/config.inc.php';
require_once dirname(__FILE__) . '/../../init.php';

// Check if it's an admin context or employee is logged in
$cookie = new Cookie('psAdmin');
if (!$cookie->id_employee) {
    die(json_encode(['error' => 'Unauthorized access']));
}

if (!Tools::getValue('ajax')) {
    die(json_encode(['error' => 'No direct access']));
}

$id_product = (int)Tools::getValue('id_product');
$id_products = Tools::getValue('id_products');
$active_sale = pSQL(Tools::getValue('active_sale'));

if ($id_products && is_array($id_products)) {
    $success = true;
    foreach ($id_products as $id) {
        $id = (int)$id;
        if ($id) {
            $sql = "INSERT INTO `" . _DB_PREFIX_ . "product_sale_switcher` (`id_product`, `active_sale`)
                    VALUES (" . $id . ", '" . $active_sale . "')
                    ON DUPLICATE KEY UPDATE `active_sale` = '" . $active_sale . "'";
            if (!Db::getInstance()->execute($sql)) {
                $success = false;
            }
        }
    }
    if ($success) {
        die(json_encode(['success' => true]));
    } else {
        die(json_encode(['error' => 'Database error during bulk update']));
    }
} elseif ($id_product) {
    $sql = "INSERT INTO `" . _DB_PREFIX_ . "product_sale_switcher` (`id_product`, `active_sale`)
            VALUES (" . (int)$id_product . ", '" . $active_sale . "')
            ON DUPLICATE KEY UPDATE `active_sale` = '" . $active_sale . "'";
    
    if (Db::getInstance()->execute($sql)) {
        die(json_encode(['success' => true]));
    } else {
        die(json_encode(['error' => 'Database error']));
    }
}

die(json_encode(['error' => 'Missing product ID']));
