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
$active_sale = pSQL(Tools::getValue('active_sale'));

if ($id_product) {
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
