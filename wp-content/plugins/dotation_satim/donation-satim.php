<?php
/**
 * Plugin Name: Dons SATIM - Ordre des Médecins Dentistes
 * Description: Système de dons en ligne avec paiement SATIM/BaridiMob
 * Version: 1.0
 * Author: Mohamed Bouberraga
 */
// protection standars pour wordpress empeche lacces au fihcier 
if (!defined('ABSPATH')) {
    exit;
}

// ========================================
// CLASSE PRINCIPALE
// ========================================

class Donation_SATIM_Plugin {
    
    public function __construct() {
        // Créer la table des dons
        register_activation_hook(__FILE__, array($this, 'create_donations_table'));
        
        // Shortcode formulaire
        add_shortcode('formulaire_don', array($this, 'render_donation_form'));
        
        // AJAX traitement
        add_action('wp_ajax_nopriv_process_donation', array($this, 'process_donation'));
        add_action('wp_ajax_process_donation', array($this, 'process_donation'));
        
        // Menu admin
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Page de paramètres
        add_action('admin_init', array($this, 'register_settings'));
        
        // Scripts
        add_action('wp_footer', array($this, 'add_scripts'));
    }
    
    /**
     * CRÉER LA TABLE DES DONS
     */
    public function create_donations_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'donations';
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            donor_name varchar(255) NOT NULL,
            donor_email varchar(255) NOT NULL,
            donor_phone varchar(50) NOT NULL,
            amount decimal(10,2) NOT NULL,
            status varchar(50) DEFAULT 'pending',
            transaction_id varchar(255),
            payment_date datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    /**
     * AJOUTER MENU ADMIN
     */
    public function add_admin_menu() {
        add_menu_page(
            'Dons',
            '💝 Dons',
            'manage_options',
            'donations-list',
            array($this, 'render_donations_list'),
            'dashicons-heart',
            30
        );
        
        add_submenu_page(
            'donations-list',
            'Paramètres',
            '⚙️ Paramètres SATIM',
            'manage_options',
            'donations-settings',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * ENREGISTRER LES PARAMÈTRES
     */
    public function register_settings() {
        register_setting('donation_settings', 'donation_merchant_id');
        register_setting('donation_settings', 'donation_terminal_id');
        register_setting('donation_settings', 'donation_secret_key');
        register_setting('donation_settings', 'donation_satim_url');
        register_setting('donation_settings', 'donation_mode');
    }
    
    /**
     * PAGE PARAMÈTRES ADMIN
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1>⚙️ Paramètres SATIM</h1>
            
            <div style="background: #fff3cd; padding: 15px; border-left: 4px solid #ffc107; margin: 20px 0;">
                <strong>⚠️ IMPORTANT :</strong> Ces identifiants sont fournis par votre banque lors de la création du compte marchand SATIM.
            </div>
            
            <form method="post" action="options.php">
                <?php settings_fields('donation_settings'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label>Merchant ID *</label>
                        </th>
                        <td>
                            <input type="text" name="donation_merchant_id" 
                                   value="<?php echo esc_attr(get_option('donation_merchant_id', '123456789')); ?>" 
                                   class="regular-text" placeholder="123456789">
                            <p class="description">Numéro marchand fourni par SATIM</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label>Terminal ID *</label>
                        </th>
                        <td>
                            <input type="text" name="donation_terminal_id" 
                                   value="<?php echo esc_attr(get_option('donation_terminal_id', '001')); ?>" 
                                   class="regular-text" placeholder="001">
                            <p class="description">Numéro terminal fourni par SATIM</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label>Secret Key *</label>
                        </th>
                        <td>
                            <input type="password" name="donation_secret_key" 
                                   value="<?php echo esc_attr(get_option('donation_secret_key', 'YOUR_SECRET_KEY_HERE')); ?>" 
                                   class="regular-text" placeholder="Clé secrète">
                            <p class="description">Clé secrète fournie par SATIM (gardez-la confidentielle !)</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label>URL SATIM</label>
                        </th>
                        <td>
                            <input type="text" name="donation_satim_url" 
                                   value="<?php echo esc_attr(get_option('donation_satim_url', 'https://payment.satim.dz')); ?>" 
                                   class="regular-text">
                            <p class="description">URL de paiement SATIM</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label>Mode</label>
                        </th>
                        <td>
                            <?php $mode = get_option('donation_mode', 'test'); ?>
                            <label>
                                <input type="radio" name="donation_mode" value="test" <?php checked($mode, 'test'); ?>>
                                🧪 Test (pour tester)
                            </label>
                            <br>
                            <label>
                                <input type="radio" name="donation_mode" value="production" <?php checked($mode, 'production'); ?>>
                                🚀 Production (paiements réels)
                            </label>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button('💾 Enregistrer les paramètres'); ?>
            </form>
            
            <hr>
            
            <h2>📋 Guide rapide</h2>
            <ol>
                <li>Contactez votre banque pour obtenir un compte marchand SATIM</li>
                <li>Remplissez les identifiants ci-dessus</li>
                <li>Utilisez le mode "Test" pour vérifier que tout fonctionne</li>
                <li>Passez en mode "Production" quand vous êtes prêt</li>
                <li>Ajoutez le shortcode <code>[formulaire_don]</code> sur une page</li>
            </ol>
        </div>
        <?php
    }
    
    /**
     * LISTE DES DONS ADMIN
     */
    public function render_donations_list() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'donations';
        
        $donations = $wpdb->get_results("SELECT * FROM $table_name ORDER BY payment_date DESC");
        
        $total = $wpdb->get_var("SELECT SUM(amount) FROM $table_name WHERE status = 'completed'");
        $count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE status = 'completed'");
        
        ?>
        <div class="wrap">
            <h1>💝 Liste des Dons</h1>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin: 20px 0;">
                <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 20px; border-radius: 10px; color: white;">
                    <h3 style="margin: 0; color: white;">Total collecté</h3>
                    <p style="font-size: 32px; margin: 10px 0; font-weight: bold;"><?php echo number_format($total, 2); ?> DA</p>
                </div>
                
                <div style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); padding: 20px; border-radius: 10px; color: white;">
                    <h3 style="margin: 0; color: white;">Nombre de dons</h3>
                    <p style="font-size: 32px; margin: 10px 0; font-weight: bold;"><?php echo $count; ?></p>
                </div>
                
                <div style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); padding: 20px; border-radius: 10px; color: white;">
                    <h3 style="margin: 0; color: white;">Don moyen</h3>
                    <p style="font-size: 32px; margin: 10px 0; font-weight: bold;"><?php echo $count > 0 ? number_format($total / $count, 2) : 0; ?> DA</p>
                </div>
            </div>
            
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nom</th>
                        <th>Email</th>
                        <th>Téléphone</th>
                        <th>Montant</th>
                        <th>Statut</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($donations)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px;">
                                Aucun don pour le moment
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($donations as $don): ?>
                        <tr>
                            <td><?php echo $don->id; ?></td>
                            <!-- utuliser esc_html protection contre les attack xss -->
                            <td><?php echo esc_html($don->donor_name); ?></td>
                            <td><?php echo esc_html($don->donor_email); ?></td>
                            <td><?php echo esc_html($don->donor_phone); ?></td>
                            <td><strong><?php echo number_format($don->amount, 2); ?> DA</strong></td>
                            <td>
                                <?php if ($don->status == 'completed'): ?>
                                    <span style="color: green;">✅ Payé</span>
                                <?php elseif ($don->status == 'pending'): ?>
                                    <span style="color: orange;">⏳ En attente</span>
                                <?php else: ?>
                                    <span style="color: red;">❌ Échoué</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('d/m/Y H:i', strtotime($don->payment_date)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
    
    /**
     * FORMULAIRE DE DON (FRONT-END)
     */
    public function render_donation_form() {
        ob_start();
        ?>
        
        <div id="donation-satim-container">
            
            <div class="donation-header">
                <h2>💝 Faire un don</h2>

                <p>Ordre Régional des Médecins Dentistes de TIZI-OUZOU</p>
            </div>
            
            <form id="donation-form">
                
                <div class="donation-section">
                    <h3>Choisissez le montant</h3>
                    
                    <div class="amount-options">
                        <label class="amount-option">
                            <input type="radio" name="amount" value="1000" required>
                            <span class="amount-label">1000 DA</span>
                        </label>
                        
                        <label class="amount-option">
                            <input type="radio" name="amount" value="2000" required>
                            <span class="amount-label">2000 DA</span>
                        </label>
                        
                        <label class="amount-option">
                            <input type="radio" name="amount" value="3000" required>
                            <span class="amount-label">3000 DA</span>
                        </label>
                        
                        <label class="amount-option">
                            <input type="radio" name="amount" value="4000" required>
                            <span class="amount-label">4000 DA</span>
                        </label>
                    </div>
                    
                    <div class="custom-amount">
                        <label class="amount-option">
                            <input type="radio" name="amount" value="custom" id="custom-amount-radio">
                            <span class="amount-label">Autre montant</span>
                        </label>
                        <input type="number" id="custom-amount-input" placeholder="Entrez le montant" min="100" style="display:none; margin-top: 10px; width: 100%; padding: 12px; border: 2px solid #667eea; border-radius: 8px;">
                    </div>
                </div>
                
                <div class="donation-section">
                    <h3>Vos informations</h3>
                    
                    <div class="form-field">
                        <label>Nom complet *</label>
                        <input type="text" name="donor_name" required placeholder="Ex: Ahmed Benali">
                    </div>
                    
                    <div class="form-field">
                        <label>Email *</label>
                        <input type="email" name="donor_email" required placeholder="Ex: ahmed@email.com">
                    </div>
                    
                    <div class="form-field">
                        <label>Téléphone *</label>
                        <input type="tel" name="donor_phone" required placeholder="Ex: 0555 123 456">
                    </div>
                </div>
                
                <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('donation_nonce'); ?>">
                
                <div id="donation-message"></div>
                
                <button type="submit" id="donation-submit" class="donation-btn">
                    <span id="btn-text">🔒 Payer maintenant avec SATIM</span>
                    <span id="btn-loader" style="display:none;">⏳ Redirection vers SATIM...</span>
                </button>
                
                <div class="payment-info">
                    <p>🔐 Paiement 100% sécurisé via SATIM</p>
                    <p>💳 Accepte : CIB, Edahabia (BaridiMob)</p>
                </div>
                
            </form>
            
        </div>
        
        <?php
        return ob_get_clean();
    }
    
    /**
     * TRAITER LE DON
     */
    public function process_donation() {
        
        // Vérifier le nonce Protection contre les attaques CSRF.
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'donation_nonce')) {
            wp_send_json_error(array('message' => 'Erreur de sécurité'));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'donations';
        
        // Récupérer les données et les nettoyer 
        $donor_name = sanitize_text_field($_POST['donor_name']);
        $donor_email = sanitize_email($_POST['donor_email']);
        $donor_phone = sanitize_text_field($_POST['donor_phone']);
        $amount = floatval($_POST['amount']);
        
        // Insérer dans la base de données demande preparer pour linsertion 
        $wpdb->insert(
            $table_name,
            array(
                'donor_name' => $donor_name,
                'donor_email' => $donor_email,
                'donor_phone' => $donor_phone,
                'amount' => $amount,
                'status' => 'pending'
            )
        );
      
        $donation_id = $wpdb->insert_id;
        
        // Préparer les paramètres SATIM
        // exemple 
        $merchant_id = get_option('donation_merchant_id', '123456789'); 
        $terminal_id = get_option('donation_terminal_id', '001');
        $satim_url = get_option('donation_satim_url', 'https://payment.satim.dz');
        
        // URL de retour
        $return_url = home_url('/merci-don/?donation_id=' . $donation_id);
        
        // Générer l'URL SATIM
        $payment_url = $satim_url . '/pay?' . http_build_query(array(
            'merchant_id' => $merchant_id,
            'terminal_id' => $terminal_id,
            'amount' => $amount * 100, // SATIM utilise les centimes
            'order_id' => 'DON-' . $donation_id,
            'currency' => 'DZD',
            'return_url' => $return_url,
            'customer_name' => $donor_name,
            'customer_email' => $donor_email
        ));
        
        wp_send_json_success(array(
            'message' => 'Redirection vers SATIM...',
            'redirect_url' => $payment_url
        ));
    }
    
    /**
     * AJOUTER CSS ET JAVASCRIPT
     */
    public function add_scripts() {
        ?>
        <style>
#donation-satim-container {
    max-width: 850px;
    margin: 10px auto;
    background: #fff;
    border-radius: 10px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    overflow: hidden;
}

.donation-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 20px 50px;
    text-align: center;
    color: #fff;
}

.donation-header h2 {
    margin: 0 0 5px 0;
    font-size: 22px;
    font-weight: 700;
}

.donation-header p {
    margin: 0;
    font-size: 14px;
    opacity: 0.95;
}

#donation-form {
    padding: 25px 50px;
}

.donation-section {
    margin-bottom: 15px;
}

.donation-section h3 {
    margin: 0 0 10px 0;
    color: #2E3F7C;
    font-size: 16px;
    font-weight: 700;
}

.amount-options {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr 1fr;
    gap: 15px;
    margin-bottom: 10px;
}

.amount-option {
    position: relative;
    cursor: pointer;
}

.amount-option input[type="radio"] {
    position: absolute;
    opacity: 0;
}

.amount-label {
    display: block;
    padding: 12px 20px;
    background: #f8f9fa;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    text-align: center;
    font-size: 16px;
    font-weight: 700;
    color: #2E3F7C;
    transition: all 0.3s ease;
}

.amount-option input[type="radio"]:checked + .amount-label {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
    border-color: #667eea;
    transform: translateY(-3px);
    box-shadow: 0 6px 15px rgba(102, 126, 234, 0.3);
}

.custom-amount {
    grid-column: 1 / -1;
}

.form-field {
    margin-bottom: 12px;
}

.form-field label {
    display: block;
    margin-bottom: 5px;
    font-size: 13px;
    font-weight: 600;
    color: #333;
}

.form-field input {
    width: 100%;
    padding: 10px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 6px;
    font-size: 14px;
    transition: all 0.3s ease;
    box-sizing: border-box;
}

.form-field input:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.1);
}

#donation-message {
    padding: 10px;
    margin: 12px 0;
    border-radius: 6px;
    font-size: 13px;
    text-align: center;
    display: none;
    font-weight: 600;
}

#donation-message.error {
    background: #ffebee;
    color: #c62828;
    border: 2px solid #ef5350;
    display: block;
}

#donation-message.success {
    background: #e8f5e9;
    color: #2e7d32;
    border: 2px solid #4caf50;
    display: block;
}

.donation-btn {
    width: 100%;
    padding: 12px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s ease;
}

.donation-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(102, 126, 234, 0.4);
}

.donation-btn:disabled {
    background: #ccc;
    cursor: not-allowed;
    transform: none;
}

.payment-info {
    text-align: center;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px dashed #e0e0e0;
}

.payment-info p {
    margin: 3px 0;
    font-size: 12px;
    color: #666;
}

        </style>
        
        <script>
        jQuery(document).ready(function($) {
            
            // Gérer le montant personnalisé
            $('#custom-amount-radio').on('change', function() {
                $('#custom-amount-input').show().focus();
            });
            
            $('input[name="amount"]:not(#custom-amount-radio)').on('change', function() {
                $('#custom-amount-input').hide();
            });
            
            // Soumission du formulaire
            $('#donation-form').on('submit', function(e) {
                e.preventDefault();
                
                var amount = $('input[name="amount"]:checked').val();
                
                if (amount === 'custom') {
                    amount = $('#custom-amount-input').val();
                    if (!amount || amount < 100) {
                        $('#donation-message').addClass('error').text('❌ Veuillez entrer un montant minimum de 100 DA').show();
                        return;
                    }
                }
                
                var formData = $(this).serializeArray();
                var data = {};
                
                $.each(formData, function(i, field) {
                    data[field.name] = field.value;
                });
                
                data.amount = amount;
                data.action = 'process_donation';
                
                $('#donation-message').removeClass('error success').hide();
                $('#donation-submit').prop('disabled', true);
                $('#btn-text').hide();
                $('#btn-loader').show();
                
                $.ajax({
                    url: '<?php echo admin_url('admin-ajax.php'); ?>',
                    type: 'POST',
                    data: data,
                    success: function(response) {
                        if (response.success) {
                            $('#donation-message').addClass('success').text('✅ Redirection vers SATIM...').show();
                            
                            // Redirection vers SATIM
                            setTimeout(function() {
                                window.location.href = response.data.redirect_url;
                            }, 1000);
                        } else {
                            $('#donation-message').addClass('error').text('❌ ' + response.data.message).show();
                            $('#donation-submit').prop('disabled', false);
                            $('#btn-text').show();
                            $('#btn-loader').hide();
                        }
                    },
                    error: function() {
                        $('#donation-message').addClass('error').text('❌ Erreur de connexion').show();
                        $('#donation-submit').prop('disabled', false);
                        $('#btn-text').show();
                        $('#btn-loader').hide();
                    }
                });
            });
        });
        </script>
        <?php
    }
}

// Initialiser le plugin
new Donation_SATIM_Plugin();