<?php
/**
 * Settings tab under WooCommerce > Settings > Filter subscriptions.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Settings {

	const TAB = 'ofs_subscriptions';

	/** Custom field type: month + day pickers, stored as MM-DD. */
	const FIELD_MONTH_DAY = 'ofs_month_day';

	/** Custom field type: read-only preview of the next dates. */
	const FIELD_PREVIEW = 'ofs_schedule_preview';

	const OPT_CATEGORY       = 'ofs_category_id';
	const OPT_RESTRICT       = 'ofs_restrict_to_category';
	const OPT_DATE_1         = 'ofs_dispatch_date_1';
	const OPT_DATE_2         = 'ofs_dispatch_date_2';
	const OPT_CUTOFF_DAYS    = 'ofs_cutoff_days';
	const OPT_LEAD_DAYS      = 'ofs_order_lead_days';
	const OPT_MIN_GAP_DAYS   = 'ofs_min_gap_days';

	const DEFAULTS = array(
		self::OPT_RESTRICT     => 'yes',
		self::OPT_DATE_1       => '03-15',
		self::OPT_DATE_2       => '09-15',
		self::OPT_CUTOFF_DAYS  => 14,
		self::OPT_LEAD_DAYS    => 5,
		self::OPT_MIN_GAP_DAYS => 60,
	);

	/** Days per month; February is capped at 28 because 29 Feb does not exist every year. */
	const DAYS_IN_MONTH = array( 1 => 31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );

	/** @var int[]|null Per-request cache of the category and its children. */
	protected static ?array $category_ids = null;

	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 60 );
		add_action( 'woocommerce_settings_tabs_' . self::TAB, array( __CLASS__, 'render' ) );
		add_action( 'woocommerce_update_options_' . self::TAB, array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_admin_field_' . self::FIELD_MONTH_DAY, array( __CLASS__, 'render_month_day' ) );
		add_action( 'woocommerce_admin_field_' . self::FIELD_PREVIEW, array( __CLASS__, 'render_preview' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::OPT_DATE_1, array( __CLASS__, 'sanitize_month_day' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::OPT_DATE_2, array( __CLASS__, 'sanitize_month_day' ), 10, 3 );
	}

	public static function add_tab( array $tabs ) : array {
		$tabs[ self::TAB ] = __( 'Filter subscriptions', 'ostberg-filter-subscriptions' );
		return $tabs;
	}

	public static function render() {
		woocommerce_admin_fields( self::fields() );
	}

	public static function save() {
		woocommerce_update_options( self::fields() );
		self::$category_ids = null;

		if ( get_option( self::OPT_DATE_1 ) === get_option( self::OPT_DATE_2 ) ) {
			WC_Admin_Settings::add_error( __( 'The two dispatch dates are the same. Subscriptions will then be delivered once a year.', 'ostberg-filter-subscriptions' ) );
		}

		// Changes must lock before the renewal order is created and charged.
		if ( self::cutoff_days() < self::lead_days() ) {
			update_option( self::OPT_CUTOFF_DAYS, self::lead_days() );
			WC_Admin_Settings::add_error( __( 'The change cutoff cannot be shorter than the order lead time. The cutoff was set to the lead time.', 'ostberg-filter-subscriptions' ) );
		}
	}

	public static function fields() : array {
		$categories = array( '' => __( '— Select —', 'ostberg-filter-subscriptions' ) );
		foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) as $term ) {
			$categories[ $term->term_id ] = sprintf( '%s (%d)', $term->name, $term->count );
		}

		return array(
			array(
				'title' => __( 'Which products', 'ostberg-filter-subscriptions' ),
				'type'  => 'title',
				'desc'  => __( 'Products in the chosen category (and its subcategories) automatically get the choice "Buy once" or "Subscribe" on the product page, using the storewide subscription plans under WooCommerce > Settings > Subscriptions. Nothing needs to be set on each product.', 'ostberg-filter-subscriptions' ),
				'id'    => 'ofs_products',
			),
			array(
				'title'   => __( 'Subscription category', 'ostberg-filter-subscriptions' ),
				'id'      => self::OPT_CATEGORY,
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'css'     => 'min-width:300px;',
				'options' => $categories,
			),
			array(
				'title'   => __( 'Only this category', 'ostberg-filter-subscriptions' ),
				'id'      => self::OPT_RESTRICT,
				'type'    => 'checkbox',
				'default' => self::DEFAULTS[ self::OPT_RESTRICT ],
				'desc'    => __( 'Turn subscriptions off on all products outside the category, even if they were set up by hand.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ofs_products',
			),
			array(
				'title' => __( 'Dispatch dates', 'ostberg-filter-subscriptions' ),
				'type'  => 'title',
				'desc'  => __( 'Subscriptions are delivered on two fixed dates every year. The renewal order is created and charged a few days before each dispatch date, so M3 and the warehouse have time.', 'ostberg-filter-subscriptions' ),
				'id'    => 'ofs_dates',
			),
			array(
				'title'   => __( 'First dispatch date', 'ostberg-filter-subscriptions' ),
				'id'      => self::OPT_DATE_1,
				'type'    => self::FIELD_MONTH_DAY,
				'default' => self::DEFAULTS[ self::OPT_DATE_1 ],
			),
			array(
				'title'   => __( 'Second dispatch date', 'ostberg-filter-subscriptions' ),
				'id'      => self::OPT_DATE_2,
				'type'    => self::FIELD_MONTH_DAY,
				'default' => self::DEFAULTS[ self::OPT_DATE_2 ],
			),
			array(
				'title'             => __( 'Order lead time', 'ostberg-filter-subscriptions' ),
				'id'                => self::OPT_LEAD_DAYS,
				'type'              => 'number',
				'default'           => self::DEFAULTS[ self::OPT_LEAD_DAYS ],
				'css'               => 'width:80px;',
				'custom_attributes' => array( 'min' => 0, 'max' => 60 ),
				'desc'              => __( 'days before the dispatch date the renewal order is created and charged.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'title'             => __( 'Change cutoff', 'ostberg-filter-subscriptions' ),
				'id'                => self::OPT_CUTOFF_DAYS,
				'type'              => 'number',
				'default'           => self::DEFAULTS[ self::OPT_CUTOFF_DAYS ],
				'css'               => 'width:80px;',
				'custom_attributes' => array( 'min' => 0, 'max' => 90 ),
				'desc'              => __( 'days before the dispatch date customers can no longer change or skip the delivery.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'title'             => __( 'Minimum gap after first delivery', 'ostberg-filter-subscriptions' ),
				'id'                => self::OPT_MIN_GAP_DAYS,
				'type'              => 'number',
				'default'           => self::DEFAULTS[ self::OPT_MIN_GAP_DAYS ],
				'css'               => 'width:80px;',
				'custom_attributes' => array( 'min' => 0, 'max' => 180 ),
				'desc'              => __( 'days. If the customer gets a delivery at checkout, the next fixed date is skipped when it is closer than this.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'title' => __( 'Next dates', 'ostberg-filter-subscriptions' ),
				'type'  => self::FIELD_PREVIEW, // No id: nothing to save.
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ofs_dates',
			),
			array(
				'title' => __( 'Panel API', 'ostberg-filter-subscriptions' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: 1: REST URL, 2: header name */
					__( 'The panel reads and changes subscriptions at %1$s with this key in the header %2$s. The panel key of Genio M3 Order Sync (X-M3OS-Panel-Key) also works.', 'ostberg-filter-subscriptions' ),
					'<code>' . esc_html( rest_url( 'ostberg-subs/v1/' ) ) . '</code>',
					'<code>X-OFS-Panel-Key</code>'
				),
				'id'    => 'ofs_panel',
			),
			array(
				'title'             => __( 'API key', 'ostberg-filter-subscriptions' ),
				'id'                => 'ofs_panel_api_key',
				'type'              => 'text',
				'css'               => 'min-width: 28em; font-family: monospace;',
				'custom_attributes' => array( 'readonly' => 'readonly' ),
				'desc'              => __( 'To get a new key, empty the database option ofs_panel_api_key; a new one is created on the next admin page.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ofs_panel',
			),
		);
	}

	/**
	 * Month and day dropdowns for a MM-DD option.
	 *
	 * @param array $field Field definition.
	 */
	public static function render_month_day( array $field ) {
		$value = (string) get_option( $field['id'], $field['default'] ?? '' );
		[ $month, $day ] = self::split_month_day( $value ) ?? array( 1, 1 );
		$id = esc_attr( $field['id'] );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo $id; ?>_month"><?php echo esc_html( $field['title'] ); ?></label>
			</th>
			<td class="forminp ofs-month-day">
				<select id="<?php echo $id; ?>_day" name="<?php echo $id; ?>[day]" style="width:80px;" data-ofs-day>
					<?php for ( $d = 1; $d <= 31; $d++ ) : ?>
						<option value="<?php echo esc_attr( $d ); ?>" <?php selected( $day, $d ); ?>><?php echo esc_html( $d ); ?></option>
					<?php endfor; ?>
				</select>
				<select id="<?php echo $id; ?>_month" name="<?php echo $id; ?>[month]" style="width:160px;" data-ofs-month>
					<?php for ( $m = 1; $m <= 12; $m++ ) : ?>
						<option value="<?php echo esc_attr( $m ); ?>" data-days="<?php echo esc_attr( self::DAYS_IN_MONTH[ $m ] ); ?>" <?php selected( $month, $m ); ?>>
							<?php echo esc_html( ucfirst( wp_date( 'F', gmmktime( 12, 0, 0, $m, 1, 2025 ) ) ) ); ?>
						</option>
					<?php endfor; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Same date every year.', 'ostberg-filter-subscriptions' ); ?></p>
			</td>
		</tr>
		<?php
		self::print_month_day_script();
	}

	/**
	 * Store the two dropdowns as MM-DD.
	 *
	 * @param mixed $value     Sanitized value (unused, raw value is read).
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 * @return string
	 */
	public static function sanitize_month_day( $value, $option, $raw_value ) {
		$month = is_array( $raw_value ) ? (int) ( $raw_value['month'] ?? 0 ) : 0;
		$day   = is_array( $raw_value ) ? (int) ( $raw_value['day'] ?? 0 ) : 0;
		$md    = self::join_month_day( $month, $day );
		if ( null === $md ) {
			WC_Admin_Settings::add_error( __( 'An invalid dispatch date was ignored.', 'ostberg-filter-subscriptions' ) );
			return (string) get_option( $option['id'], self::DEFAULTS[ $option['id'] ] ?? '' );
		}
		return $md;
	}

	/**
	 * "MM-DD" from month and day, with days past the end of the month
	 * clamped (e.g. 31 April -> 04-30). Null if the month is invalid.
	 */
	public static function join_month_day( int $month, int $day ) : ?string {
		if ( $month < 1 || $month > 12 || $day < 1 ) {
			return null;
		}
		$day = min( $day, self::DAYS_IN_MONTH[ $month ] );
		return sprintf( '%02d-%02d', $month, $day );
	}

	/**
	 * @return int[]|null [month, day] or null if not a valid MM-DD.
	 */
	public static function split_month_day( string $value ) : ?array {
		if ( ! OFS_Schedule::is_valid_month_day( $value ) ) {
			return null;
		}
		return array( (int) substr( $value, 0, 2 ), (int) substr( $value, 3, 2 ) );
	}

	/**
	 * The next two dispatch dates with their order and cutoff dates, based
	 * on the saved settings.
	 */
	public static function render_preview( array $field ) {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $field['title'] ); ?></th>
			<td class="forminp">
				<?php
				try {
					$schedule = self::schedule();
					$dispatch = $schedule->next_dispatch( new DateTimeImmutable( 'now', wp_timezone() ) );
					$rows     = array( $dispatch, $schedule->following_dispatch( $dispatch ) );
				} catch ( Exception $e ) {
					$rows = array();
				}
				if ( ! $rows ) {
					echo '<p>' . esc_html__( 'Save valid dates to see the schedule.', 'ostberg-filter-subscriptions' ) . '</p>';
				} else {
					?>
					<table class="widefat striped" style="max-width:640px;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Dispatch', 'ostberg-filter-subscriptions' ); ?></th>
								<th><?php esc_html_e( 'Changes lock', 'ostberg-filter-subscriptions' ); ?></th>
								<th><?php esc_html_e( 'Order created and charged', 'ostberg-filter-subscriptions' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $d ) : ?>
								<tr>
									<td><strong><?php echo esc_html( self::format_date( $d ) ); ?></strong></td>
									<td><?php echo esc_html( self::format_date( $schedule->cutoff_for( $d ) ) ); ?></td>
									<td><?php echo esc_html( self::format_date( $schedule->order_date_for( $d ) ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description"><?php esc_html_e( 'Based on the saved settings and the shop time zone. A new subscription bought today gets the first row.', 'ostberg-filter-subscriptions' ); ?></p>
					<?php
				}
				?>
			</td>
		</tr>
		<?php
	}

	protected static function format_date( DateTimeImmutable $date ) : string {
		return wp_date( get_option( 'date_format' ), $date->getTimestamp(), wp_timezone() );
	}

	/**
	 * Limit the day list to the chosen month's length.
	 */
	protected static function print_month_day_script() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<script>
		( function () {
			function sync( cell ) {
				var month = cell.querySelector( '[data-ofs-month]' );
				var day = cell.querySelector( '[data-ofs-day]' );
				var max = parseInt( month.options[ month.selectedIndex ].getAttribute( 'data-days' ), 10 );
				for ( var i = 0; i < day.options.length; i++ ) {
					day.options[ i ].hidden = parseInt( day.options[ i ].value, 10 ) > max;
				}
				if ( parseInt( day.value, 10 ) > max ) {
					day.value = String( max );
				}
			}
			document.addEventListener( 'DOMContentLoaded', function () {
				document.querySelectorAll( '.ofs-month-day' ).forEach( function ( cell ) {
					sync( cell );
					cell.querySelector( '[data-ofs-month]' ).addEventListener( 'change', function () { sync( cell ); } );
				} );
			} );
		}() );
		</script>
		<?php
	}

	/**
	 * The two dispatch days as text in the shop language, e.g.
	 * "15. mars og 15. september".
	 */
	public static function dispatch_month_days() : string {
		$out = array();
		foreach ( array( get_option( self::OPT_DATE_1, self::DEFAULTS[ self::OPT_DATE_1 ] ), get_option( self::OPT_DATE_2, self::DEFAULTS[ self::OPT_DATE_2 ] ) ) as $md ) {
			$parts = self::split_month_day( (string) $md );
			if ( $parts ) {
				/* translators: date format for a day and month without year, see https://www.php.net/manual/datetime.format.php */
				$out[] = date_i18n( __( 'F j', 'ostberg-filter-subscriptions' ), mktime( 12, 0, 0, $parts[0], $parts[1], 2001 ) );
			}
		}
		$out = array_values( array_unique( $out ) );
		if ( count( $out ) < 2 ) {
			return (string) ( $out[0] ?? '' );
		}
		/* translators: 1: first date, 2: second date */
		return sprintf( __( '%1$s and %2$s', 'ostberg-filter-subscriptions' ), $out[0], $out[1] );
	}

	public static function category_id() : int {
		return (int) get_option( self::OPT_CATEGORY, 0 );
	}

	public static function restrict_to_category() : bool {
		return 'yes' === get_option( self::OPT_RESTRICT, self::DEFAULTS[ self::OPT_RESTRICT ] );
	}

	/**
	 * The subscription category and all its subcategories.
	 *
	 * @return int[]
	 */
	public static function category_ids() : array {
		if ( null === self::$category_ids ) {
			$category           = self::category_id();
			$children           = $category ? get_term_children( $category, 'product_cat' ) : array();
			self::$category_ids = $category ? array_map( 'intval', array_merge( array( $category ), is_array( $children ) ? $children : array() ) ) : array();
		}
		return self::$category_ids;
	}

	public static function product_in_category( int $product_id ) : bool {
		$ids = self::category_ids();
		return $ids && has_term( $ids, 'product_cat', $product_id );
	}

	public static function cutoff_days() : int {
		return (int) get_option( self::OPT_CUTOFF_DAYS, self::DEFAULTS[ self::OPT_CUTOFF_DAYS ] );
	}

	public static function lead_days() : int {
		return (int) get_option( self::OPT_LEAD_DAYS, self::DEFAULTS[ self::OPT_LEAD_DAYS ] );
	}

	/**
	 * Schedule built from the saved settings.
	 */
	public static function schedule() : OFS_Schedule {
		return new OFS_Schedule(
			array(
				(string) get_option( self::OPT_DATE_1, self::DEFAULTS[ self::OPT_DATE_1 ] ),
				(string) get_option( self::OPT_DATE_2, self::DEFAULTS[ self::OPT_DATE_2 ] ),
			),
			self::cutoff_days(),
			self::lead_days(),
			(int) get_option( self::OPT_MIN_GAP_DAYS, self::DEFAULTS[ self::OPT_MIN_GAP_DAYS ] ),
			wp_timezone()
		);
	}
}
