<?php

/**
 * Plugin Name: Simple Gold Rates
 * Description: Display gold prices from Google Sheets with real-time volatility animation and mobile-responsive design Goto settings > Gold Rates to configure.
 * Version: 2.1.1
 * Author: Tiran Chanuka
 * Text Domain: simple-gold-rates
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Plugin constants - prevent duplicate definitions
if (!defined('SGR_VERSION')) {
    define('SGR_VERSION', '2.0.0');
}
if (!defined('SGR_PLUGIN_DIR')) {
    define('SGR_PLUGIN_DIR', plugin_dir_path(__FILE__));
}
if (!defined('SGR_PLUGIN_URL')) {
    define('SGR_PLUGIN_URL', plugin_dir_url(__FILE__));
}
if (!defined('SGR_ASSETS_URL')) {
    define('SGR_ASSETS_URL', SGR_PLUGIN_URL . 'assets/');
}

/**
 * Admin Settings
 */
if (!class_exists('SGR_Admin')) {
    class SGR_Admin
    {
        public function __construct()
        {
            add_action('admin_menu', [$this, 'add_menu']);
            add_action('admin_init', [$this, 'register_settings']);
            add_action('admin_init', [$this, 'handle_manual_sync']);
        }

        public function add_menu()
        {
            add_options_page(
                'Gold Rates Settings',
                'Gold Rates',
                'manage_options',
                'sgr-settings',
                [$this, 'settings_page']
            );
        }

        public function register_settings()
        {
            register_setting('sgr-group', 'sgr_google_sheet_url');
            register_setting('sgr-group', 'sgr_volatility_interval', ['default' => 2000]);
            register_setting('sgr-group', 'sgr_volatility_range', ['default' => 2000]);
            register_setting('sgr-group', 'sgr_enable_volatility', ['default' => 1]);
        }

        public function handle_manual_sync()
        {
            if (isset($_GET['sgr_sync']) && $_GET['sgr_sync'] == '1' && current_user_can('manage_options')) {
                check_admin_referer('sgr_manual_sync', 'sgr_nonce');
                SGR_Data::fetch_from_google_sheets();
                wp_redirect(admin_url('options-general.php?page=sgr-settings&synced=1'));
                exit;
            }
        }

        public function settings_page()
        {
            $prices = get_option('sgr_rates_data', []);
            $last_updated = get_option('sgr_last_updated');
            $karat_map = ['24' => '100%', '22' => '91.7%', '21' => '87.5%', '18' => '75%'];
            $sync_url = wp_nonce_url(admin_url('?sgr_sync=1'), 'sgr_manual_sync', 'sgr_nonce');

            // Get active tab
            $active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'settings';
?>
            <div class="wrap">
                <h1>🏆 Gold Rates Plugin</h1>

                <?php if (isset($_GET['synced'])): ?>
                    <div class="notice notice-success is-dismissible">
                        <p>✅ Prices synced successfully!</p>
                    </div>
                <?php endif; ?>

                <h2 class="nav-tab-wrapper">
                    <a href="?page=sgr-settings&tab=settings" class="nav-tab <?php echo $active_tab == 'settings' ? 'nav-tab-active' : ''; ?>">
                        ⚙️ Settings
                    </a>
                    <a href="?page=sgr-settings&tab=setup" class="nav-tab <?php echo $active_tab == 'setup' ? 'nav-tab-active' : ''; ?>">
                        📋 Setup Guide
                    </a>
                </h2>

                <div class="tab-content" style="margin-top: 20px;">

                    <?php if ($active_tab == 'settings'): ?>
                        <!-- Settings Tab -->
                        <form method="post" action="options.php">
                            <?php settings_fields('sgr-group'); ?>

                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="sgr_google_sheet_url">Google Apps Script URL</label>
                                    </th>
                                    <td>
                                        <input type="url" id="sgr_google_sheet_url" name="sgr_google_sheet_url"
                                            value="<?php echo esc_attr(get_option('sgr_google_sheet_url')); ?>"
                                            class="regular-text" required />
                                        <p class="description">Enter your Google Apps Script Web App URL</p>
                                    </td>
                                </tr>

                                <tr>
                                    <th scope="row">
                                        <label for="sgr_volatility_interval">Volatility Interval (ms)</label>
                                    </th>
                                    <td>
                                        <input type="number" id="sgr_volatility_interval" name="sgr_volatility_interval"
                                            value="<?php echo esc_attr(get_option('sgr_volatility_interval', 2000)); ?>"
                                            min="500" step="100" />
                                        <p class="description">How often prices update (default: 2000ms = 2 seconds)</p>
                                    </td>
                                </tr>

                                <tr>
                                    <th scope="row">
                                        <label for="sgr_volatility_range">Volatility Range (± LKR)</label>
                                    </th>
                                    <td>
                                        <input type="number" id="sgr_volatility_range" name="sgr_volatility_range"
                                            value="<?php echo esc_attr(get_option('sgr_volatility_range', 2000)); ?>"
                                            min="0" step="100" />
                                        <p class="description">Random price fluctuation range (default: ±2000 LKR)</p>
                                    </td>
                                </tr>

                                <tr>
                                    <th scope="row">Enable Volatility Animation</th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="sgr_enable_volatility" value="1"
                                                <?php checked(1, get_option('sgr_enable_volatility', 1)); ?> />
                                            Show real-time price fluctuations
                                        </label>
                                    </td>
                                </tr>
                            </table>

                            <?php submit_button(); ?>
                        </form>

                        <hr style="margin: 30px 0;">

                        <!-- Current Rates Display -->
                        <h2>📊 Current Gold Rates</h2>

                        <?php if ($last_updated): ?>
                            <p><strong>Last Updated:</strong> <?php echo date('F j, Y g:i A', strtotime($last_updated)); ?></p>
                        <?php endif; ?>

                        <p>
                            <a href="<?php echo esc_url($sync_url); ?>" class="button button-primary">
                                🔄 Sync Prices Now
                            </a>
                        </p>

                        <?php if (!empty($prices)): ?>
                            <style>
                                .sgr-admin-grid {
                                    display: grid;
                                    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                                    gap: 20px;
                                    margin-top: 20px;
                                }

                                .sgr-admin-card {
                                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                                    border-radius: 12px;
                                    padding: 20px;
                                    color: #fff;
                                    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                                }

                                .sgr-admin-card-header {
                                    display: flex;
                                    justify-content: space-between;
                                    align-items: center;
                                    margin-bottom: 16px;
                                    padding-bottom: 12px;
                                    border-bottom: 2px solid rgba(255, 255, 255, 0.2);
                                }

                                .sgr-admin-badge {
                                    background: #ffbf00;
                                    color: #222;
                                    padding: 6px 16px;
                                    border-radius: 20px;
                                    font-weight: 700;
                                    font-size: 15px;
                                }

                                .sgr-admin-percentage {
                                    font-size: 14px;
                                    opacity: 0.9;
                                }

                                .sgr-admin-price-row {
                                    display: flex;
                                    justify-content: space-between;
                                    margin-bottom: 8px;
                                    font-size: 15px;
                                }

                                .sgr-admin-price-value {
                                    font-weight: 700;
                                    font-family: monospace;
                                }

                                .sgr-admin-inactive {
                                    opacity: 0.5;
                                    filter: grayscale(1);
                                }
                            </style>

                            <div class="sgr-admin-grid">
                                <?php
                                // Sort admin cards in descending order: 24, 22, 21, 18
                                krsort($prices);
                                foreach ($prices as $karat => $data):
                                    $active = !empty($data['active']) && $data['active'] == 1;
                                    $percentage = $karat_map[$karat] ?? '';
                                ?>
                                    <div class="sgr-admin-card <?php echo !$active ? 'sgr-admin-inactive' : ''; ?>">
                                        <div class="sgr-admin-card-header">
                                            <span class="sgr-admin-badge"><?php echo esc_html($karat); ?>K</span>
                                            <span class="sgr-admin-percentage"><?php echo esc_html($percentage); ?></span>
                                        </div>
                                        <div class="sgr-admin-card-body">
                                            <div class="sgr-admin-price-row">
                                                <span>Buying:</span>
                                                <span class="sgr-admin-price-value" style="color: #90EE90;">
                                                    <?php echo number_format($data['buying'], 2); ?>
                                                </span>
                                            </div>
                                            <div class="sgr-admin-price-row">
                                                <span>Selling:</span>
                                                <span class="sgr-admin-price-value" style="color: #FFB6C1;">
                                                    <?php echo number_format($data['selling'], 2); ?>
                                                </span>
                                            </div>
                                            <?php if (!$active): ?>
                                                <div style="text-align: center; margin-top: 10px; opacity: 0.7;">Inactive</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="notice notice-warning">
                                <p>No data available. Click "Sync Prices Now" to fetch from Google Sheets.</p>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($active_tab == 'setup'): ?>
                        <!-- Setup Guide Tab -->
                        <div class="sgr-setup-guide" style="max-width: 900px;">

                            <div class="card" style="padding: 20px; margin-bottom: 20px;">
                                <h2>📋 Google Apps Script Setup Guide</h2>
                                <p>Follow these steps to connect your Google Sheet with the plugin:</p>
                            </div>

                            <div class="card" style="padding: 20px; margin-bottom: 20px;">
                                <h3>Step 1: Prepare Your Google Sheet</h3>
                                <p>Make sure your sheet has the following structure:</p>
                                <table class="wp-list-table widefat fixed striped" style="margin-top: 10px;">
                                    <thead>
                                        <tr>
                                            <th>Column A</th>
                                            <th>Column B</th>
                                            <th>Column C</th>
                                            <th>Column D</th>
                                            <th>Column E</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td colspan="5" style="text-align: center; font-weight: bold;">Headers (Row 3)</td>
                                        </tr>
                                        <tr>
                                            <td>Karat</td>
                                            <td>%(optional)</td>
                                            <td>Buying</td>
                                            <td>Selling</td>
                                            <td>Active</td>
                                        </tr>
                                        <tr>
                                            <td colspan="5" style="text-align: center; font-weight: bold;">Data (Row 4-7)</td>
                                        </tr>
                                        <tr>
                                            <td>24K</td>
                                            <td>100%</td>
                                            <td>366000</td>
                                            <td>374000</td>
                                            <td>1</td>
                                        </tr>
                                        <tr>
                                            <td>22K</td>
                                            <td>91.7%</td>
                                            <td>336000</td>
                                            <td>342000</td>
                                            <td>1</td>
                                        </tr>
                                        <tr>
                                            <td>21K</td>
                                            <td>87.5%</td>
                                            <td>322000</td>
                                            <td>327000</td>
                                            <td>1</td>
                                        </tr>
                                        <tr>
                                            <td>18K</td>
                                            <td>75%</td>
                                            <td>274000</td>
                                            <td>281000</td>
                                            <td>1</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p style="margin-top: 10px;"><strong>Note:</strong> Active column should be 1 (show) or 0 (hide)</p>
                            </div>

                            <div class="card" style="padding: 20px; margin-bottom: 20px;">
                                <h3>Step 2: Add Apps Script Code</h3>
                                <ol>
                                    <li>Open your Google Sheet</li>
                                    <li>Click <strong>Extensions → Apps Script</strong></li>
                                    <li>Delete any existing code</li>
                                    <li>Copy and paste this code:</li>
                                </ol>
                                <textarea readonly style="width: 100%; height: 300px; font-family: monospace; margin-top: 10px; padding: 10px; background: #f5f5f5;" onclick="this.select()">function doGet() {
  var sheet = SpreadsheetApp.getActiveSpreadsheet().getSheetByName('Sheet1');
  
  var data = {
    '24': { 
      'buying': sheet.getRange('C4').getValue(),
      'selling': sheet.getRange('D4').getValue(), 
      'active': sheet.getRange('E4').getValue() 
    },
    '22': { 
      'buying': sheet.getRange('C5').getValue(),
      'selling': sheet.getRange('D5').getValue(), 
      'active': sheet.getRange('E5').getValue() 
    },
    '21': { 
      'buying': sheet.getRange('C6').getValue(),
      'selling': sheet.getRange('D6').getValue(), 
      'active': sheet.getRange('E6').getValue() 
    },
    '18': { 
      'buying': sheet.getRange('C7').getValue(),
      'selling': sheet.getRange('D7').getValue(), 
      'active': sheet.getRange('E7').getValue() 
    }
  };
  
  return ContentService.createTextOutput(JSON.stringify(data))
    .setMimeType(ContentService.MimeType.JSON);
}</textarea>
                                <p style="margin-top: 10px;"><strong>⚠️ Important:</strong> If your sheet name is not "Sheet1", change it in the code above.</p>
                            </div>

                            <div class="card" style="padding: 20px; margin-bottom: 20px;">
                                <h3>Step 3: Deploy as Web App</h3>
                                <ol>
                                    <li>Click <strong>Deploy → New deployment</strong></li>
                                    <li>Click the gear icon ⚙️ and select <strong>Web app</strong></li>
                                    <li>Set the following:
                                        <ul style="margin-left: 20px; margin-top: 5px;">
                                            <li><strong>Description:</strong> Gold Rates API</li>
                                            <li><strong>Execute as:</strong> Me</li>
                                            <li><strong>Who has access:</strong> Anyone</li>
                                        </ul>
                                    </li>
                                    <li>Click <strong>Deploy</strong></li>
                                    <li>Click <strong>Authorize access</strong> and allow permissions</li>
                                    <li><strong>Copy the Web App URL</strong> (it looks like: <code>https://script.google.com/macros/s/AKfycb.../exec</code>)</li>
                                </ol>
                            </div>

                            <div class="card" style="padding: 20px; margin-bottom: 20px; background: #d4edda; border-left: 4px solid #28a745;">
                                <h3 style="margin-top: 0;">Step 4: Test the URL</h3>
                                <ol>
                                    <li>Paste the Web App URL in your browser</li>
                                    <li>You should see JSON data like: <code>{"24":{"buying":366000,"selling":374000,"active":1}...}</code></li>
                                    <li>✅ If you see the data → Script is working!</li>
                                    <li>❌ If you see an error → Check cell references and sheet name</li>
                                </ol>
                            </div>

                            <div class="card" style="padding: 20px; background: #cce5ff; border-left: 4px solid #004085;">
                                <h3 style="margin-top: 0;">Step 5: Connect to WordPress</h3>
                                <ol>
                                    <li>Go to <a href="?page=sgr-settings&tab=settings">Settings tab</a></li>
                                    <li>Paste the Web App URL in <strong>Google Apps Script URL</strong> field</li>
                                    <li>Click <strong>Save Changes</strong></li>
                                    <li>Go to <a href="?page=sgr-settings&tab=rates">Current Rates tab</a></li>
                                    <li>Click <strong>🔄 Sync Prices Now</strong></li>
                                    <li>Add shortcode <code>[gold_price_table]</code> to any page</li>
                                </ol>
                            </div>

                        </div>

                    <?php endif; ?>

                </div>
            </div>
        <?php
        }
    }
} // End if (!class_exists('SGR_Admin'))

/**
 * Data Management
 */
if (!class_exists('SGR_Data')) {
    class SGR_Data
    {
        public static function fetch_from_google_sheets()
        {
            $url = get_option('sgr_google_sheet_url');
            if (empty($url)) {
                return false;
            }

            $response = wp_remote_get($url . '?t=' . time(), ['timeout' => 15]);

            if (is_wp_error($response)) {
                error_log('SGR Error: ' . $response->get_error_message());
                return false;
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if (!empty($data) && is_array($data)) {
                update_option('sgr_rates_data', $data);
                update_option('sgr_last_updated', current_time('mysql'));
                return true;
            }

            return false;
        }
    }
} // End if (!class_exists('SGR_Data'))

/**
 * Frontend Display
 */
if (!class_exists('SGR_Frontend')) {
    class SGR_Frontend
    {
        public function __construct()
        {
            add_shortcode('gold_price_table', [$this, 'render_shortcode']);
            add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        }

        public function enqueue_assets()
        {
            if (!is_singular() && !is_page()) {
                return;
            }

            global $post;
            if (!has_shortcode($post->post_content ?? '', 'gold_price_table')) {
                return;
            }

            wp_enqueue_style(
                'sgr-frontend',
                SGR_ASSETS_URL . 'css/frontend.css',
                [],
                SGR_VERSION
            );

            wp_enqueue_script(
                'sgr-frontend',
                SGR_ASSETS_URL . 'js/frontend.js',
                ['jquery'],
                SGR_VERSION,
                true
            );
        }

        public function render_shortcode($atts)
        {
            $prices = get_option('sgr_rates_data', []);

            if (empty($prices)) {
                SGR_Data::fetch_from_google_sheets();
                $prices = get_option('sgr_rates_data', []);
            }

            if (empty($prices)) {
                return '<p style="text-align:center;">Loading gold rates...</p>';
            }

            $interval = get_option('sgr_volatility_interval', 2000);
            $range = get_option('sgr_volatility_range', 2000);
            $karat_map = ['24' => '100%', '22' => '91.7%', '21' => '87.5%', '18' => '75%'];

            ob_start();
        ?>
            <div class="sgr-cards-container" id="sgr-cards" data-interval="<?php echo esc_attr($interval); ?>" data-range="<?php echo esc_attr($range); ?>">
                <?php
                // Sort cards in descending order: 24, 22, 21, 18
                krsort($prices);
                foreach ($prices as $karat => $data):
                    if (empty($data['active']) || $data['active'] != 1) continue;
                    $percentage = $karat_map[$karat] ?? '';
                ?>
                    <div class="sgr-card" data-karat="<?php echo esc_attr($karat); ?>" data-base-buy="<?php echo esc_attr($data['buying']); ?>" data-base-sell="<?php echo esc_attr($data['selling']); ?>">
                        <div class="sgr-card-header">
                            <span class="sgr-badge"><?php echo esc_html($karat); ?>K</span>
                            <span class="sgr-percentage"><?php echo esc_html($percentage); ?></span>
                        </div>
                        <div class="sgr-card-body">
                            <div class="sgr-price-row">
                                <span class="sgr-label">Buying</span>
                                <span class="sgr-price sgr-buy-price"><?php echo number_format($data['buying'], 2); ?></span>
                            </div>
                            <div class="sgr-price-row">
                                <span class="sgr-label">Selling</span>
                                <span class="sgr-price sgr-sell-price"><?php echo number_format($data['selling'], 2); ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
<?php
            return ob_get_clean();
        }
    }
} // End if (!class_exists('SGR_Frontend'))

/**
 * Cron Jobs
 */
if (!class_exists('SGR_Cron')) {
    class SGR_Cron
    {
        public function __construct()
        {
            add_action('sgr_hourly_sync', [SGR_Data::class, 'fetch_from_google_sheets']);
            add_filter('cron_schedules', [$this, 'add_custom_cron_interval']);
        }

        public function add_custom_cron_interval($schedules)
        {
            $schedules['every_30_minutes'] = array(
                'interval' => 1800, // 30 minutes in seconds
                'display'  => __('Every 30 Minutes')
            );
            return $schedules;
        }

        public static function activate()
        {
            if (!wp_next_scheduled('sgr_hourly_sync')) {
                wp_schedule_event(time(), 'every_30_minutes', 'sgr_hourly_sync');
            }

            // Set defaults
            add_option('sgr_volatility_interval', 2000);
            add_option('sgr_volatility_range', 2000);
            add_option('sgr_enable_volatility', 1);

            // Initial fetch
            SGR_Data::fetch_from_google_sheets();
        }

        public static function deactivate()
        {
            wp_clear_scheduled_hook('sgr_hourly_sync');
        }
    }
} // End if (!class_exists('SGR_Cron'))

// Initialize plugin - prevent duplicate initialization
if (!function_exists('sgr_init')) {
    function sgr_init()
    {
        new SGR_Admin();
        new SGR_Frontend();
        new SGR_Cron();
    }
    add_action('plugins_loaded', 'sgr_init');
}

// Activation/Deactivation hooks
if (class_exists('SGR_Cron')) {
    register_activation_hook(__FILE__, [SGR_Cron::class, 'activate']);
    register_deactivation_hook(__FILE__, [SGR_Cron::class, 'deactivate']);
}
