<?php

if (!defined('ABSPATH')) {
	exit;
}

class RS_LatePoint_First_Consultation_Coupon {
	const OPTION_KEY = 'rs_latepoint_first_consultation_coupon_settings';
	const TABLE_SUFFIX = 'rs_latepoint_coupon_redemptions';

	/**
	 * @var self|null
	 */
	protected static $instance = null;

	public static function instance() {
		if (null === static::$instance) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	public static function activate() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name = $wpdb->prefix . self::TABLE_SUFFIX;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_fingerprint varchar(64) NOT NULL,
			customer_email varchar(190) DEFAULT '' NOT NULL,
			latepoint_customer_id bigint(20) unsigned DEFAULT NULL,
			order_id bigint(20) unsigned DEFAULT NULL,
			coupon_code varchar(100) DEFAULT '' NOT NULL,
			redeemed_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY customer_fingerprint (customer_fingerprint),
			KEY latepoint_customer_id (latepoint_customer_id),
			KEY customer_email (customer_email),
			KEY order_id (order_id)
		) {$charset_collate};";

		dbDelta($sql);

		if (!get_option(self::OPTION_KEY)) {
			add_option(
				self::OPTION_KEY,
				array(
					'enabled' => 'yes',
					'service_ids' => '',
					'banner_text' => 'Your first consultation is free if you have not booked before.',
					'success_text' => 'First consultation discount applied automatically.',
				)
			);
		}
	}

	protected function __construct() {
		add_action('admin_menu', array($this, 'register_settings_page'));
		add_action('admin_init', array($this, 'register_settings'));

		add_action('latepoint_after_verify_step_content', array($this, 'render_info_banner'), 20, 1);
		add_action('latepoint_cart_calculate_prices', array($this, 'apply_coupon_to_cart'), 20, 1);
		add_action('latepoint_order_created', array($this, 'capture_redemption'), 20, 1);

		add_filter('latepoint_cart_price_breakdown_rows', array($this, 'add_discount_to_cart_breakdown'), 20, 3);
		add_filter('latepoint_order_price_breakdown_rows', array($this, 'add_discount_to_order_breakdown'), 20, 4);
	}

	public function register_settings_page() {
		add_submenu_page(
			'latepoint',
			__('First Consultation Free', 'rs-latepoint-free-consultation'),
			__('First Consultation Free', 'rs-latepoint-free-consultation'),
			'manage_options',
			'rs-latepoint-first-consultation-coupon',
			array($this, 'render_settings_page')
		);
	}

	public function register_settings() {
		register_setting(
			'rs_latepoint_first_consultation_coupon',
			self::OPTION_KEY,
			array($this, 'sanitize_settings')
		);

		add_settings_section(
			'rs_latepoint_first_consultation_coupon_main',
			__('Automatic Free Consultation Settings', 'rs-latepoint-free-consultation'),
			array($this, 'render_settings_intro'),
			'rs-latepoint-first-consultation-coupon'
		);

		add_settings_field(
			'enabled',
			__('Enable automatic discount', 'rs-latepoint-free-consultation'),
			array($this, 'render_enabled_field'),
			'rs-latepoint-first-consultation-coupon',
			'rs_latepoint_first_consultation_coupon_main'
		);

		add_settings_field(
			'service_ids',
			__('Eligible service IDs', 'rs-latepoint-free-consultation'),
			array($this, 'render_service_ids_field'),
			'rs-latepoint-first-consultation-coupon',
			'rs_latepoint_first_consultation_coupon_main'
		);

		add_settings_field(
			'banner_text',
			__('Info message', 'rs-latepoint-free-consultation'),
			array($this, 'render_banner_text_field'),
			'rs-latepoint-first-consultation-coupon',
			'rs_latepoint_first_consultation_coupon_main'
		);

		add_settings_field(
			'success_text',
			__('Discount message', 'rs-latepoint-free-consultation'),
			array($this, 'render_success_text_field'),
			'rs-latepoint-first-consultation-coupon',
			'rs_latepoint_first_consultation_coupon_main'
		);
	}

	public function sanitize_settings($input) {
		$service_ids = isset($input['service_ids']) ? wp_unslash($input['service_ids']) : '';
		$service_ids = preg_replace('/[^0-9,\s]/', '', $service_ids);
		$service_ids = implode(',', array_filter(array_map('trim', explode(',', (string) $service_ids))));

		return array(
			'enabled' => (!empty($input['enabled']) && 'yes' === $input['enabled']) ? 'yes' : 'no',
			'service_ids' => $service_ids,
			'banner_text' => isset($input['banner_text']) ? sanitize_text_field(wp_unslash($input['banner_text'])) : '',
			'success_text' => isset($input['success_text']) ? sanitize_text_field(wp_unslash($input['success_text'])) : '',
		);
	}

	public function render_settings_intro() {
		echo '<p>' . esc_html__('This version does not use coupon codes. It automatically makes the first eligible consultation free once LatePoint knows who the customer is.', 'rs-latepoint-free-consultation') . '</p>';
	}

	public function render_enabled_field() {
		$settings = $this->get_settings();
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[enabled]" value="yes" <?php checked('yes', $settings['enabled']); ?> />
			<?php esc_html_e('Enable first consultation free', 'rs-latepoint-free-consultation'); ?>
		</label>
		<?php
	}

	public function render_service_ids_field() {
		$settings = $this->get_settings();
		?>
		<input type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[service_ids]" value="<?php echo esc_attr($settings['service_ids']); ?>" placeholder="12,34" />
		<p class="description"><?php esc_html_e('Comma-separated LatePoint service IDs. Leave blank to allow any service.', 'rs-latepoint-free-consultation'); ?></p>
		<?php
	}

	public function render_banner_text_field() {
		$settings = $this->get_settings();
		?>
		<input type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[banner_text]" value="<?php echo esc_attr($settings['banner_text']); ?>" />
		<?php
	}

	public function render_success_text_field() {
		$settings = $this->get_settings();
		?>
		<input type="text" class="regular-text" name="<?php echo esc_attr(self::OPTION_KEY); ?>[success_text]" value="<?php echo esc_attr($settings['success_text']); ?>" />
		<?php
	}

	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e('First Consultation Free', 'rs-latepoint-free-consultation'); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields('rs_latepoint_first_consultation_coupon');
				do_settings_sections('rs-latepoint-first-consultation-coupon');
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	public function render_info_banner($current_step_code) {
		if (!$this->is_enabled() || !class_exists('OsCartsHelper') || 'verify' !== (string) $current_step_code) {
			return;
		}

		$cart = OsCartsHelper::get_or_create_cart();
		if (!$cart) {
			return;
		}

		$message = ((float) $cart->get_coupon_discount() > 0) ? $this->get_settings()['success_text'] : $this->get_settings()['banner_text'];
		if (!$message) {
			return;
		}

		echo '<div class="rs-first-consultation-banner" style="margin-top:16px;padding:12px 14px;border-radius:10px;background:#f6f6fb;color:#49557a;font-weight:500;">' . esc_html($message) . '</div>';
	}

	public function apply_coupon_to_cart($cart) {
		if (!$this->is_enabled() || !$cart || !is_object($cart)) {
			return;
		}

		$cart->coupon_discount = 0;
		$cart->coupon_code = '';

		foreach ($cart->get_items() as $item) {
			$item->coupon_discount = 0;
			$item->coupon_code = '';
			$item->total = $item->subtotal;
		}

		$identity = $this->extract_customer_identity_for_cart();
		if (empty($identity['fingerprint'])) {
			$cart->total = $cart->subtotal;
			return;
		}

		if ($this->customer_has_redeemed($identity['fingerprint'], $identity['customer_id'], $identity['email'])) {
			$cart->total = $cart->subtotal;
			return;
		}

		$applied = false;
		foreach ($cart->get_items() as $item) {
			if (!$this->is_eligible_cart_item($item)) {
				continue;
			}

			$item->coupon_code = 'AUTO-FIRST-FREE';
			$item->coupon_discount = (float) $item->subtotal;
			$item->total = max(0, (float) $item->subtotal - (float) $item->coupon_discount);
			$applied = true;
			break;
		}

		if (!$applied) {
			$cart->total = $cart->subtotal;
			return;
		}

		$cart->coupon_code = 'AUTO-FIRST-FREE';
		$cart->coupon_discount = 0;
		$cart->total = 0;

		foreach ($cart->get_items() as $item) {
			$cart->coupon_discount += (float) $item->coupon_discount;
			$cart->total += (float) $item->total;
		}
	}

	public function add_discount_to_cart_breakdown($rows, $cart, $rows_to_hide) {
		$discount = (float) $cart->get_coupon_discount();
		if ($discount <= 0) {
			return $rows;
		}

		$rows['after_subtotal'][] = array(
			'label' => __('First consultation discount', 'rs-latepoint-free-consultation'),
			'raw_value' => 0 - $discount,
			'value' => '-' . OsMoneyHelper::format_price($discount, true, false),
			'type' => 'credit',
		);

		if (isset($rows['total']['label'])) {
			$rows['total']['raw_value'] = OsMoneyHelper::pad_to_db_format($cart->get_total());
			$rows['total']['value'] = OsMoneyHelper::format_price($cart->get_total(), true, false);
		}

		if (isset($rows['balance']['label'])) {
			$rows['balance']['raw_value'] = OsMoneyHelper::pad_to_db_format($cart->get_total());
			$rows['balance']['value'] = OsMoneyHelper::format_price($cart->get_total(), true, false);
		}

		return $rows;
	}

	public function add_discount_to_order_breakdown($rows, $order, $rows_to_hide, $force_recalculate) {
		$discount = (float) $order->coupon_discount;
		if ($discount <= 0) {
			return $rows;
		}

		$rows['after_subtotal'][] = array(
			'label' => __('First consultation discount', 'rs-latepoint-free-consultation'),
			'raw_value' => 0 - $discount,
			'value' => '-' . OsMoneyHelper::format_price($discount, true, false),
			'type' => 'credit',
		);

		return $rows;
	}

	public function capture_redemption($order) {
		if (!$this->is_enabled() || !$order || !is_object($order) || (float) $order->coupon_discount <= 0) {
			return;
		}

		$customer = $order->get_customer();
		$fingerprint = $this->build_customer_fingerprint(
			!empty($customer->id) ? (int) $customer->id : 0,
			!empty($customer->email) ? (string) $customer->email : ''
		);

		if (!$fingerprint || $this->customer_has_redeemed($fingerprint, !empty($customer->id) ? (int) $customer->id : 0, !empty($customer->email) ? (string) $customer->email : '')) {
			return;
		}

		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . self::TABLE_SUFFIX,
			array(
				'customer_fingerprint' => $fingerprint,
				'customer_email' => !empty($customer->email) ? sanitize_email($customer->email) : '',
				'latepoint_customer_id' => !empty($customer->id) ? (int) $customer->id : null,
				'order_id' => !empty($order->id) ? (int) $order->id : null,
				'coupon_code' => 'AUTO-FIRST-FREE',
				'redeemed_at' => current_time('mysql'),
			),
			array('%s', '%s', '%d', '%d', '%s', '%s')
		);
	}

	public function get_settings() {
		$defaults = array(
			'enabled' => 'yes',
			'service_ids' => '',
			'banner_text' => 'Your first consultation is free if you have not booked before.',
			'success_text' => 'First consultation discount applied automatically.',
		);

		return wp_parse_args(get_option(self::OPTION_KEY, array()), $defaults);
	}

	public function is_enabled() {
		return ('yes' === $this->get_settings()['enabled']) && class_exists('OsCartsHelper');
	}

	public function get_allowed_service_ids() {
		$service_ids = trim((string) $this->get_settings()['service_ids']);
		if ('' === $service_ids) {
			return array();
		}

		return array_map('intval', array_filter(array_map('trim', explode(',', $service_ids))));
	}

	public function is_eligible_cart_item($item) {
		if (!$item || !method_exists($item, 'is_booking') || !$item->is_booking()) {
			return false;
		}

		$booking = $item->build_original_object_from_item_data();
		$service_id = !empty($booking->service_id) ? (int) $booking->service_id : 0;
		if (!$service_id) {
			return false;
		}

		$allowed_service_ids = $this->get_allowed_service_ids();
		if (empty($allowed_service_ids)) {
			return true;
		}

		return in_array($service_id, $allowed_service_ids, true);
	}

	public function extract_customer_identity_for_cart() {
		$customer_id = 0;
		$email = '';

		if (class_exists('OsAuthHelper')) {
			$logged_in_customer = OsAuthHelper::get_logged_in_customer();
			if ($logged_in_customer && !empty($logged_in_customer->id)) {
				$customer_id = (int) $logged_in_customer->id;
				$email = !empty($logged_in_customer->email) ? sanitize_email($logged_in_customer->email) : '';
			}
		}

		if (!$email && class_exists('OsStepsHelper')) {
			$customer = OsStepsHelper::get_customer_object();
			if ($customer) {
				if (!empty($customer->id)) {
					$customer_id = (int) $customer->id;
				}
				if (!empty($customer->email)) {
					$email = sanitize_email($customer->email);
				}
			}
		}

		if (!$email && $customer_id) {
			$customer = new OsCustomerModel($customer_id);
			if (!empty($customer->email)) {
				$email = sanitize_email($customer->email);
			}
		}

		return array(
			'customer_id' => $customer_id,
			'email' => $email,
			'fingerprint' => $this->build_customer_fingerprint($customer_id, $email),
		);
	}

	public function build_customer_fingerprint($customer_id, $email) {
		if (!empty($customer_id)) {
			return hash('sha256', 'latepoint_customer:' . (int) $customer_id);
		}

		$email = sanitize_email($email);
		if ($email) {
			return hash('sha256', 'email:' . strtolower($email));
		}

		return '';
	}

	public function customer_has_redeemed($fingerprint, $customer_id = 0, $email = '') {
		global $wpdb;

		$table_name = $wpdb->prefix . self::TABLE_SUFFIX;

		if ($customer_id) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table_name} WHERE latepoint_customer_id = %d LIMIT 1",
					(int) $customer_id
				)
			);

			if ($exists) {
				return true;
			}
		}

		$email = sanitize_email($email);
		if ($email) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table_name} WHERE customer_email = %s LIMIT 1",
					$email
				)
			);

			if ($exists) {
				return true;
			}
		}

		if (!$fingerprint) {
			return false;
		}

		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE customer_fingerprint = %s LIMIT 1",
				$fingerprint
			)
		);

		return (bool) $exists;
	}
}
