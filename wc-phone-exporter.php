<?php
/**
 * Plugin Name:       خروجی اکسل و CSV شماره موبایل کاربران و مشتریان
 * Plugin URI:        https://m-salehi.com
 * Description:       استخراج شماره موبایل کاربران وردپرس و مشتریان ووکامرس (شامل Billing Phone، Phone و Wupp Mobile) بر اساس بازه تاریخی در قالب فایل Excel و CSV.
 * Version:           1.3.1
 * Author:            Mohammad Salehi
 * Author URI:        https://m-salehi.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       wc-phone-exporter
 *
 * @package           WC_User_Phone_Exporter
 * @author            Mohammad Salehi <https://m-salehi.com>
 * @copyright         2026 Mohammad Salehi. All rights reserved.
 */

// جلوگیری از دسترسی مستقیم به فایل
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// جلوگیری از خطای Fatal Error در صورت لود شدن همزمان دو نسخه در لحظه بروزرسانی
if ( ! class_exists( 'WC_User_Phone_Exporter' ) ) {

	/**
	 * کلاس اصلی افزونه استخراج شماره موبایل کاربران و مشتریان ووکامرس
	 *
	 * @since      1.0.0
	 * @package    WC_User_Phone_Exporter
	 * @author     Mohammad Salehi (Telegram: @Omsn0)
	 */
	class WC_User_Phone_Exporter {

		/**
		 * نسخه فعلی افزونه
		 *
		 * @var string
		 */
		const VERSION = '1.3.1';

		/**
		 * نام ثابت پوشه افزونه
		 *
		 * @var string
		 */
		const SLUG = 'wc-phone-exporter';

		/**
		 * سازنده کلاس و ثبت هوک‌های وردپرس
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
			add_action( 'admin_init', array( $this, 'handle_export_request' ) );

			// هوک‌های نرمال‌سازی نام پوشه ZIP و جایگزینی نسخه هنگام آپلود مجدد
			add_filter( 'upgrader_source_selection', array( $this, 'normalize_uploaded_plugin_folder' ), 10, 4 );
			add_filter( 'upgrader_package_options', array( $this, 'enable_plugin_overwrite_on_upload' ) );
		}

		/**
		 * یکسان‌سازی نام پوشه استخراج شده از فایل ZIP با پوشه فعلی افزونه
		 *
		 * @param string      $source        مسیر موقت پوشه استخراج شده.
		 * @param string      $remote_source مسیر موقت فایل ZIP.
		 * @param WP_Upgrader $upgrader      نمونه کلاس نصب‌کننده وردپرس.
		 * @param array       $hook_extra    اطلاعات تکمیلی فرآیند نصب.
		 * @return string|WP_Error
		 */
		public function normalize_uploaded_plugin_folder( $source, $remote_source, $upgrader, $hook_extra ) {
			global $wp_filesystem;

			if ( is_wp_error( $source ) || ! isset( $hook_extra['type'] ) || 'plugin' !== $hook_extra['type'] ) {
				return $source;
			}

			$target_main_file = trailingslashit( $source ) . 'wc-phone-exporter.php';
			if ( ! $wp_filesystem->exists( $target_main_file ) ) {
				return $source;
			}

			$current_plugin_dir = dirname( plugin_basename( __FILE__ ) );
			$desired_slug       = ( '.' !== $current_plugin_dir && ! empty( $current_plugin_dir ) ) ? $current_plugin_dir : self::SLUG;

			$corrected_source = trailingslashit( $remote_source ) . $desired_slug . '/';

			if ( trailingslashit( $source ) !== $corrected_source ) {
				if ( $wp_filesystem->move( $source, $corrected_source, true ) ) {
					return $corrected_source;
				}
			}

			return $source;
		}

		/**
		 * فعال‌سازی قابلیت جایگزینی پوشه افزونه هنگام آپلود دستی فایل ZIP از پیشخوان
		 *
		 * @param array $options تنظیمات فرآیند نصب/بروزرسانی وردپرس.
		 * @return array
		 */
		public function enable_plugin_overwrite_on_upload( $options ) {
			if ( isset( $options['hook_extra']['type'] ) && 'plugin' === $options['hook_extra']['type'] ) {
				if ( isset( $options['hook_extra']['action'] ) && 'install' === $options['hook_extra']['action'] ) {
					$options['clear_destination']           = true;
					$options['abort_if_destination_exists'] = false;
				}
			}
			return $options;
		}

		/**
		 * افزودن زیرمنو در بخش کاربران پیشخوان وردپرس
		 */
		public function add_admin_menu() {
			add_users_page(
				'خروجی موبایل کاربران و مشتریان',
				'خروجی موبایل (اکسل/CSV)',
				'manage_options',
				self::SLUG,
				array( $this, 'render_admin_page' )
			);
		}

		/**
		 * رندر کردن صفحه تنظیمات و فرم خروجی گرفتن در پیشخوان
		 */
		public function render_admin_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$default_end   = current_time( 'Y-m-d' );
			$default_start = gmdate( 'Y-m-d', strtotime( '-30 days', current_time( 'timestamp' ) ) );
			?>
			<div class="wrap" dir="rtl">
				<h1>خروجی شماره موبایل کاربران و مشتریان ووکامرس</h1>
				<p>بازه تاریخی مورد نظر را وارد کنید تا شماره‌های موبایل کاربران (شامل <code>Billing Phone</code>، <code>Phone</code> و <code>Wupp Mobile</code>) در قالب فایل اکسل یا CSV استخراج شوند.</p>

				<?php if ( isset( $_GET['wpe_error'] ) ) : ?>
					<div class="notice notice-error is-dismissible">
						<p>
							<?php
							if ( 'missing_dates' === sanitize_text_field( wp_unslash( $_GET['wpe_error'] ) ) ) {
								echo 'لطفاً هر دو فیلد «از تاریخ» و «تا تاریخ» را وارد نمایید.';
							} elseif ( 'invalid_range' === sanitize_text_field( wp_unslash( $_GET['wpe_error'] ) ) ) {
								echo 'تاریخ شروع نمی‌تواند بزرگ‌تر از تاریخ پایان باشد.';
							} else {
								echo 'خطایی در پردازش درخواست رخ داد.';
							}
							?>
						</p>
					</div>
				<?php endif; ?>

				<div class="card" style="max-width: 650px; padding: 20px; margin-top: 20px;">
					<form method="post" action="">
						<?php wp_nonce_field( 'wpe_export_action', 'wpe_export_nonce' ); ?>

						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row"><label for="start_date">از تاریخ <span style="color:red;">*</span></label></th>
									<td>
										<input type="date" name="start_date" id="start_date" value="<?php echo esc_attr( $default_start ); ?>" required class="regular-text" />
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="end_date">تا تاریخ <span style="color:red;">*</span></label></th>
									<td>
										<input type="date" name="end_date" id="end_date" value="<?php echo esc_attr( $default_end ); ?>" required class="regular-text" />
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="user_role">نقش کاربری</label></th>
									<td>
										<select name="user_role" id="user_role" class="regular-text">
											<option value="all">همه کاربران (وردپرس و ووکامرس)</option>
											<?php
											global $wp_roles;
											if ( isset( $wp_roles->roles ) && is_array( $wp_roles->roles ) ) {
												foreach ( $wp_roles->roles as $role_key => $role_info ) {
													echo '<option value="' . esc_attr( $role_key ) . '">' . esc_html( translate_user_role( $role_info['name'] ) ) . '</option>';
												}
											}
											?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row">مشتریان مهمان ووکامرس</th>
									<td>
										<label for="include_guests">
											<input type="checkbox" name="include_guests" id="include_guests" value="1" checked />
											شماره موبایل سفارش‌های ثبت‌شده توسط مشتریان مهمان (بدون حساب کاربری) در این بازه زمانی نیز اضافه شود
										</label>
									</td>
								</tr>
								<tr>
									<th scope="row">حذف شماره‌های تکراری</th>
									<td>
										<label for="unique_only">
											<input type="checkbox" name="unique_only" id="unique_only" value="1" checked />
											فقط یک رکورد به ازای هر شماره موبایل یکتا در خروجی قرار گیرد
										</label>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="export_format">فرمت فایل خروجی</label></th>
									<td>
										<select name="export_format" id="export_format" class="regular-text">
											<option value="excel">فایل اکسل (Excel .xls)</option>
											<option value="csv">فایل متنی (CSV .csv)</option>
										</select>
									</td>
								</tr>
							</tbody>
						</table>

						<p class="submit">
							<button type="submit" name="wpe_submit_export" class="button button-primary button-large">
								دریافت فایل خروجی
							</button>
						</p>
					</form>
				</div>

				<div style="margin-top: 25px; color: #646970; font-size: 13px;">
					<p>
						توسعه داده شده توسط <a href="https://m-salehi.com" target="_blank" rel="noopener noreferrer">Mohammad Salehi</a> |
						پشتیبانی تلگرام: <a href="https://t.me/Omsn0" target="_blank" rel="noopener noreferrer">@Omsn0</a> |
						نسخه <?php echo esc_html( self::VERSION ); ?>
					</p>
				</div>
			</div>
			<?php
		}

		/**
		 * پردازش فرم و تولید فایل خروجی در admin_init
		 */
		public function handle_export_request() {
			if ( ! isset( $_POST['wpe_submit_export'] ) ) {
				return;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'شما دسترسی لازم برای انجام این عملیات را ندارید.' );
			}

			if ( ! isset( $_POST['wpe_export_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpe_export_nonce'] ) ), 'wpe_export_action' ) ) {
				wp_die( 'اعتبارسنجی امنیتی ناموفق بود. لطفاً صفحه را رفرش کرده و مجدداً تلاش کنید.' );
			}

			$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
			$end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

			if ( empty( $start_date ) || empty( $end_date ) ) {
				wp_safe_redirect( add_query_arg( 'wpe_error', 'missing_dates', wp_get_referer() ) );
				exit;
			}

			if ( strtotime( $start_date ) > strtotime( $end_date ) ) {
				wp_safe_redirect( add_query_arg( 'wpe_error', 'invalid_range', wp_get_referer() ) );
				exit;
			}

			$role           = isset( $_POST['user_role'] ) ? sanitize_text_field( wp_unslash( $_POST['user_role'] ) ) : 'all';
			$include_guests = isset( $_POST['include_guests'] ) && '1' === $_POST['include_guests'];
			$unique_only    = isset( $_POST['unique_only'] ) && '1' === $_POST['unique_only'];
			$format         = isset( $_POST['export_format'] ) ? sanitize_text_field( wp_unslash( $_POST['export_format'] ) ) : 'excel';

			$export_data = $this->collect_phone_data( $start_date, $end_date, $role, $include_guests, $unique_only );

			if ( 'csv' === $format ) {
				$this->export_as_csv( $export_data );
			} else {
				$this->export_as_excel( $export_data );
			}
			exit;
		}

		/**
		 * نرمال‌سازی شماره موبایل (تبدیل اعداد فارسی/عربی به انگلیسی و استانداردسازی پیش‌شماره)
		 *
		 * @param string $phone شماره خام.
		 * @return string
		 */
		private function normalize_phone( $phone ) {
			if ( empty( $phone ) ) {
				return '';
			}

			$persian = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
			$arabic  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
			$english = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

			$phone = str_replace( $persian, $english, (string) $phone );
			$phone = str_replace( $arabic, $english, $phone );
			$phone = preg_replace( '/[^0-9+]/', '', $phone );

			if ( 0 === strpos( $phone, '+98' ) ) {
				$phone = '0' . substr( $phone, 3 );
			} elseif ( 0 === strpos( $phone, '0098' ) ) {
				$phone = '0' . substr( $phone, 4 );
			} elseif ( 10 === strlen( $phone ) && 0 === strpos( $phone, '9' ) ) {
				$phone = '0' . $phone;
			}

			return $phone;
		}

		/**
		 * جمع‌آوری اطلاعات کاربران و مشتریان در بازه تاریخی مشخص شده
		 *
		 * @param string $start_date     تاریخ شروع (Y-m-d).
		 * @param string $end_date       تاریخ پایان (Y-m-d).
		 * @param string $role           نقش کاربری.
		 * @param bool   $include_guests آیا سفارش‌های مهمان لحاظ شوند.
		 * @param bool   $unique_only    آیا شماره‌های تکراری حذف شوند.
		 * @return array
		 */
		private function collect_phone_data( $start_date, $end_date, $role, $include_guests, $unique_only ) {
			$rows        = array();
			$seen_phones = array();

			// ردیف سرستون‌ها
			$rows[] = array(
				'شناسه / نوع',
				'نام و نام خانوادگی',
				'ایمیل',
				'نقش کاربری',
				'شماره نهایی یکتا',
				'Billing Phone',
				'Phone',
				'Wupp Mobile',
				'تاریخ ثبت',
			);

			$user_args = array(
				'date_query' => array(
					array(
						'after'     => $start_date . ' 00:00:00',
						'before'    => $end_date . ' 23:59:59',
						'inclusive' => true,
					),
				),
				'orderby'    => 'registered',
				'order'      => 'DESC',
				'number'     => -1,
			);

			if ( 'all' !== $role && ! empty( $role ) ) {
				$user_args['role'] = $role;
			}

			$users = get_users( $user_args );

			foreach ( $users as $user ) {
				$user_id       = $user->ID;
				$billing_phone = $this->normalize_phone( get_user_meta( $user_id, 'billing_phone', true ) );
				$phone         = $this->normalize_phone( get_user_meta( $user_id, 'phone', true ) );

				// بررسی کلیدهای متای رایج افزونه Wupp
				$wupp_raw = get_user_meta( $user_id, 'wupp_mobile', true );
				if ( empty( $wupp_raw ) ) {
					$wupp_raw = get_user_meta( $user_id, '_wupp_mobile', true );
				}
				if ( empty( $wupp_raw ) ) {
					$wupp_raw = get_user_meta( $user_id, 'wupp_phone', true );
				}
				$wupp_mobile = $this->normalize_phone( $wupp_raw );

				// انتخاب اولین شماره معتبر به عنوان شماره نهایی
				$primary_phone = '';
				if ( ! empty( $billing_phone ) ) {
					$primary_phone = $billing_phone;
				} elseif ( ! empty( $wupp_mobile ) ) {
					$primary_phone = $wupp_mobile;
				} elseif ( ! empty( $phone ) ) {
					$primary_phone = $phone;
				}

				if ( empty( $primary_phone ) ) {
					continue;
				}

				if ( $unique_only && isset( $seen_phones[ $primary_phone ] ) ) {
					continue;
				}
				$seen_phones[ $primary_phone ] = true;

				$full_name = trim( $user->first_name . ' ' . $user->last_name );
				if ( empty( $full_name ) ) {
					$full_name = $user->display_name;
				}

				$role_label = ! empty( $user->roles ) ? implode( ', ', $user->roles ) : '-';

				$rows[] = array(
					'کاربر #' . $user_id,
					$full_name,
					$user->user_email,
					$role_label,
					$primary_phone,
					$billing_phone,
					$phone,
					$wupp_mobile,
					$user->user_registered,
				);
			}

			// استخراج مشتریان مهمان ووکامرس در صورت فعال بودن و نصب بودن ووکامرس
			if ( $include_guests && function_exists( 'wc_get_orders' ) ) {
				$orders = wc_get_orders(
					array(
						'limit'        => -1,
						'customer_id'  => 0,
						'date_created' => $start_date . '...' . $end_date,
						'return'       => 'objects',
					)
				);

				foreach ( $orders as $order ) {
					if ( ! is_a( $order, 'WC_Order' ) ) {
						continue;
					}

					$billing_phone = $this->normalize_phone( $order->get_billing_phone() );
					$wupp_order    = $this->normalize_phone( $order->get_meta( '_wupp_mobile', true ) );
					if ( empty( $wupp_order ) ) {
						$wupp_order = $this->normalize_phone( $order->get_meta( 'wupp_mobile', true ) );
					}

					$primary_phone = ! empty( $billing_phone ) ? $billing_phone : $wupp_order;

					if ( empty( $primary_phone ) ) {
						continue;
					}

					if ( $unique_only && isset( $seen_phones[ $primary_phone ] ) ) {
						continue;
					}
					$seen_phones[ $primary_phone ] = true;

					$guest_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
					$date_obj   = $order->get_date_created();
					$order_date = $date_obj ? $date_obj->date( 'Y-m-d H:i:s' ) : '-';

					$rows[] = array(
						'مهمان (سفارش #' . $order->get_id() . ')',
						! empty( $guest_name ) ? $guest_name : 'مشتری مهمان',
						$order->get_billing_email(),
						'مهمان ووکامرس',
						$primary_phone,
						$billing_phone,
						'',
						$wupp_order,
						$order_date,
					);
				}
			}

			return $rows;
		}

		/**
		 * تولید و ارسال فایل CSV سازگار با اکسل (همراه با BOM برای نمایش صحیح فارسی)
		 *
		 * @param array $data آرایه داده‌های خروجی.
		 */
		private function export_as_csv( $data ) {
			$filename = 'users-phones-' . gmdate( 'Y-m-d-H-i' ) . '.csv';

			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );

			$output = fopen( 'php://output', 'w' );
			// افزودن UTF-8 BOM برای پشتیبانی کامل از فارسی در Excel
			fwrite( $output, "\xEF\xBB\xBF" );

			foreach ( $data as $index => $row ) {
				if ( $index > 0 ) {
					// حفظ صفر ابتدای شماره‌ها در اکسل هنگام باز کردن CSV
					foreach ( array( 4, 5, 6, 7 ) as $phone_col ) {
						if ( ! empty( $row[ $phone_col ] ) ) {
							$row[ $phone_col ] = '="' . $row[ $phone_col ] . '"';
						}
					}
				}
				fputcsv( $output, $row );
			}

			fclose( $output );
		}

		/**
		 * تولید و ارسال فایل Excel (.xls) سازگار با حروف فارسی و فرمت متنی اعداد
		 *
		 * @param array $data آرایه داده‌های خروجی.
		 */
		private function export_as_excel( $data ) {
			$filename = 'users-phones-' . gmdate( 'Y-m-d-H-i' ) . '.xls';

			header( 'Content-Type: application/vnd.ms-excel; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );

			echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
			echo '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /></head>';
			echo '<body>';
			echo '<table border="1" dir="rtl">';

			foreach ( $data as $index => $row ) {
				echo '<tr>';
				foreach ( $row as $cell ) {
					$tag = ( 0 === $index ) ? 'th' : 'td';
					$bg  = ( 0 === $index ) ? ' style="background-color:#f0f0f0; font-weight:bold;"' : ' style="mso-number-format:\'\@\';"';
					echo '<' . $tag . $bg . '>' . esc_html( $cell ) . '</' . $tag . '>';
				}
				echo '</tr>';
			}

			echo '</table>';
			echo '</body></html>';
		}
	}

	new WC_User_Phone_Exporter();
}