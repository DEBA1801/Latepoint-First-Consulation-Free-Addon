<?php
/**
 * Plugin Name: Latepoint First Free Consultation Addon
 * Plugin URI: https://github.com/deba1801
 * Description: Automatically makes the first eligible LatePoint consultation free for each customer.
 * Version: 3.0.0
 * Author: Debashish Bairagi
 * License: GPL-2.0-or-later
 * Text Domain: latepoint-free-consultation
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once plugin_dir_path(__FILE__) . 'src/class-rs-latepoint-first-consultation-coupon.php';

function rs_latepoint_first_consultation_coupon() {
	return RS_LatePoint_First_Consultation_Coupon::instance();
}

register_activation_hook(__FILE__, array('RS_LatePoint_First_Consultation_Coupon', 'activate'));

rs_latepoint_first_consultation_coupon();
