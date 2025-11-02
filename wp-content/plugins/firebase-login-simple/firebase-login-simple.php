<?php
/**
 * Plugin Name: Firebase Login Complet avec Diplômes
 * Description: Connexion Firebase + Affichage Messages + Infos Personnelles + Diplômes
 * Version: 4.0 FINAL
 * Author: Mohamed Bouberaga
 */

if (!defined('ABSPATH')) {
    exit;
}

// ========================================
// CONFIGURATION
// ========================================

define('FB_API_KEY', 'AIzaSyA5tiFnUgAoUpuMpzSs5ayDPBTBmSJ0WBg');
define('FB_PROJECT_ID', 'mon-site-wordpress-443ef');
define('FB_REDIRECT_PAGE', 'information');

// ========================================
// CLASSE PRINCIPALE
// ========================================

class Firebase_Login_Complete {
    
    public function __construct() {
        // Shortcodes
        add_shortcode('firebase_login', array($this, 'render_login_form'));
        add_shortcode('firebase_user_data', array($this, 'render_user_data'));
        
        // AJAX
        add_action('wp_ajax_nopriv_firebase_do_login', array($this, 'do_login'));
        add_action('wp_ajax_firebase_do_login', array($this, 'do_login'));
        
        // Scripts
        add_action('wp_footer', array($this, 'add_scripts'));
    }
    
    /**
     * FORMULAIRE DE CONNEXION
     */
    public function render_login_form() {
        ob_start();
        ?>
        
        <div id="firebase-login-box">
            <h3>🔐 Connecter à votre compte</h3>
            
            <form id="firebase-login-form">
                
                <div class="fb-field">
                    <label>Email</label>
                    <input type="email" id="fb-email" required autocomplete="email">
                </div>
                
                <div class="fb-field">
                    <label>Mot de passe</label>
                    <input type="password" id="fb-password" required autocomplete="current-password">
                </div>
                
                <input type="hidden" id="fb-nonce" value="<?php echo wp_create_nonce('firebase_login_nonce'); ?>">
                
                <div id="fb-message"></div>
                
                <button type="submit" id="fb-submit">
                    <span id="fb-btn-text">Se connecter</span>
                    <span id="fb-loader" style="display:none;">⏳</span>
                </button>
                
            </form>
        </div>
        
        <?php
        return ob_get_clean();
    }
    
    /**
     * TRAITER LA CONNEXION
     */
    public function do_login() {
        
        // Vérifier le nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'firebase_login_nonce')) {
            wp_send_json_error(array('message' => 'Erreur de sécurité'));
        }
        
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $password = isset($_POST['password']) ? $_POST['password'] : '';
        
        if (empty($email) || empty($password)) {
            wp_send_json_error(array('message' => 'Veuillez remplir tous les champs'));
        }
        
        error_log('🔐 === DÉBUT CONNEXION ===');
        error_log('📧 Email: ' . $email);
        
        // 1. AUTHENTIFICATION FIREBASE
        $auth_result = $this->firebase_signin($email, $password);
        
        if (is_wp_error($auth_result)) {
            error_log('❌ Erreur Auth: ' . $auth_result->get_error_message());
            wp_send_json_error(array('message' => 'Email ou mot de passe incorrect'));
        }
        
        $uid = $auth_result['localId'];
        $token = $auth_result['idToken'];
        
        error_log('✅ Auth OK - UID: ' . $uid);
        
        // 2. RÉCUPÉRER INFOS PERSONNELLES (par UID)
        error_log('📋 Récupération infos personnelles...');
        $user_info = $this->get_user_info_by_uid($uid, $token);
        
        if (is_wp_error($user_info)) {
            error_log('⚠️ Erreur Infos: ' . $user_info->get_error_message());
            $user_info = null;
        } else {
            error_log('✅ Infos récupérées');
        }
        
        // 3. RÉCUPÉRER MESSAGES (par EMAIL)
        error_log('📨 Récupération messages...');
        $messages = $this->get_messages_by_email($email, $token);
        
        if (is_wp_error($messages)) {
            error_log('⚠️ Erreur Messages: ' . $messages->get_error_message());
            $messages = array();
        } else {
            error_log('✅ Messages récupérés: ' . count($messages));
        }
        
        // 4. SAUVEGARDER EN SESSION (SÉCURISÉ)
        if (!session_id()) {
            session_start();
        }
        
        $_SESSION['firebase_user'] = array(
            'uid' => $uid,
            'email' => $email,
            'token' => $token,
            'logged_in' => true,
            'login_time' => time(),
            'user_info' => $user_info,
            'messages' => $messages
        );
        
        error_log('💾 Session créée avec succès');
        error_log('🎉 === FIN CONNEXION ===');
        
        // 5. REDIRECTION
        wp_send_json_success(array(
            'message' => 'Connexion réussie !',
            'redirect' => home_url('/' . FB_REDIRECT_PAGE)
        ));
    }
    
    /**
     * CONNEXION FIREBASE AUTH
     */
    private function firebase_signin($email, $password) {
        $url = 'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword?key=' . FB_API_KEY;
        
        $response = wp_remote_post($url, array(
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode(array(
                'email' => $email,
                'password' => $password,
                'returnSecureToken' => true
            )),
            'timeout' => 15
        ));
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $code = wp_remote_retrieve_response_code($response);
        
        if ($code !== 200) {
            return new WP_Error('firebase_error', 'Identifiants incorrects');
        }
        
        return $body;
    }
    
    /**
     * RÉCUPÉRER INFOS PERSONNELLES (par UID) + DIPLÔMES
     */
    private function get_user_info_by_uid($uid, $token) {
        
        $url = 'https://firestore.googleapis.com/v1/projects/' . FB_PROJECT_ID . '/databases/(default)/documents/users';
        
        $response = wp_remote_get($url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 15
        ));
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $code = wp_remote_retrieve_response_code($response);
        
        if ($code !== 200) {
            return new WP_Error('firestore_error', 'Erreur Firestore users');
        }
        
        // Chercher le document avec le bon firebase_uid
        if (isset($body['documents']) && is_array($body['documents'])) {
            foreach ($body['documents'] as $doc) {
                $fields = $doc['fields'];
                
                $doc_uid = isset($fields['firebase_uid']['stringValue']) ? $fields['firebase_uid']['stringValue'] : '';
                
                if ($doc_uid === $uid) {
                    
                    // EXTRAIRE LES DIPLÔMES
                    $diplomes = array();
                    if (isset($fields['diplomes']['arrayValue']['values'])) {
                        foreach ($fields['diplomes']['arrayValue']['values'] as $diplome) {
                            $dip_fields = $diplome['mapValue']['fields'];
                            
                            $diplomes[] = array(
                                'titre' => isset($dip_fields['titre']['stringValue']) ? $dip_fields['titre']['stringValue'] : '',
                                'date_obtention' => isset($dip_fields['date_obtention']['stringValue']) ? $dip_fields['date_obtention']['stringValue'] : '',
                                'libelle' => isset($dip_fields['libelle']['stringValue']) ? $dip_fields['libelle']['stringValue'] : '',
                                'libelle_date' => isset($dip_fields['libelle_date']['stringValue']) ? $dip_fields['libelle_date']['stringValue'] : '',
                                'fichier' => isset($dip_fields['fichier']['stringValue']) ? $dip_fields['fichier']['stringValue'] : ''
                            );
                        }
                    }
                    
                    return array(
                        'prenom' => isset($fields['prenom']['stringValue']) ? $fields['prenom']['stringValue'] : '',
                        'nom' => isset($fields['nom']['stringValue']) ? $fields['nom']['stringValue'] : '',
                        'nom_epouse' => isset($fields['nom_epouse']['stringValue']) ? $fields['nom_epouse']['stringValue'] : '',
                        'email' => isset($fields['adresse_mail']['stringValue']) ? $fields['adresse_mail']['stringValue'] : '',
                        'telephone' => isset($fields['telephone']['stringValue']) ? $fields['telephone']['stringValue'] : '',
                        'date_naissance' => isset($fields['date_naissance']['stringValue']) ? $fields['date_naissance']['stringValue'] : '',
                        'lieu_naissance' => isset($fields['lieu_naissance']['stringValue']) ? $fields['lieu_naissance']['stringValue'] : '',
                        'situation_familiale' => isset($fields['situation_familiale']['stringValue']) ? $fields['situation_familiale']['stringValue'] : '',
                        'specialite' => isset($fields['specialite']['stringValue']) ? $fields['specialite']['stringValue'] : '',
                        'mode_exercice' => isset($fields['mode_exercice']['stringValue']) ? $fields['mode_exercice']['stringValue'] : '',
                        'adresse_1' => isset($fields['adresse1']['stringValue']) ? $fields['adresse1']['stringValue'] : '',
                        'adresse_2' => isset($fields['adresse2']['stringValue']) ? $fields['adresse2']['stringValue'] : '',
                        'code_postal' => isset($fields['code_postal']['stringValue']) ? $fields['code_postal']['stringValue'] : '',
                        'pays' => isset($fields['pays']['stringValue']) ? $fields['pays']['stringValue'] : '',
                        'created_at' => isset($fields['created_at']['stringValue']) ? $fields['created_at']['stringValue'] : '',
                        'diplomes' => $diplomes
                    );
                }
            }
        }
        
        return new WP_Error('not_found', 'Informations utilisateur non trouvées');
    }
    
    /**
     * RÉCUPÉRER MESSAGES (par EMAIL)
     */
    private function get_messages_by_email($email, $token) {
        
        $url = 'https://firestore.googleapis.com/v1/projects/' . FB_PROJECT_ID . '/databases/(default)/documents/messages';
        
        $response = wp_remote_get($url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 15
        ));
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $code = wp_remote_retrieve_response_code($response);
        
        if ($code !== 200) {
            return new WP_Error('firestore_error', 'Erreur Firestore messages');
        }
        
        // Filtrer par email
        $user_messages = array();
        
        if (isset($body['documents']) && is_array($body['documents'])) {
            foreach ($body['documents'] as $doc) {
                $fields = $doc['fields'];
                
                $doc_email = isset($fields['email']['stringValue']) ? $fields['email']['stringValue'] : '';
                
                if ($doc_email === $email) {
                    $user_messages[] = array(
                        'name' => isset($fields['name']['stringValue']) ? $fields['name']['stringValue'] : '',
                        'email' => $doc_email,
                        'subject' => isset($fields['subject']['stringValue']) ? $fields['subject']['stringValue'] : '',
                        'comment' => isset($fields['commentormessage']['stringValue']) ? $fields['commentormessage']['stringValue'] : '',
                        'created_at' => isset($fields['created_at']['stringValue']) ? $fields['created_at']['stringValue'] : '',
                        'status' => isset($fields['status']['stringValue']) ? $fields['status']['stringValue'] : '',
                        'form_name' => isset($fields['form_name']['stringValue']) ? $fields['form_name']['stringValue'] : ''
                    );
                }
            }
        }
        
        return $user_messages;
    }
    
    /**
     * AFFICHER LES DONNÉES + DIPLÔMES
     */
    public function render_user_data() {
        
        if (!session_id()) {
            session_start();
        }
        
        if (!isset($_SESSION['firebase_user']) || !$_SESSION['firebase_user']['logged_in']) {
            return '<div class="fb-error">❌ Vous devez être connecté. <a href="' . home_url('/connexion') . '">Se connecter</a></div>';
        }
        
        $user = $_SESSION['firebase_user'];
        $user_info = isset($user['user_info']) ? $user['user_info'] : null;
        $messages = isset($user['messages']) ? $user['messages'] : array();
        $diplomes = isset($user_info['diplomes']) ? $user_info['diplomes'] : array();
        
        ob_start();
        ?>
        
        <div id="firebase-user-data">
            
            <!-- INFORMATIONS PERSONNELLES -->
            <div class="fb-section">
                <div class="fb-header">
                    <h2>👤 Vos Informations Personnelles</h2>
                </div>
                
                <?php if ($user_info): ?>
                    <div class="fb-info-grid">
                        <div class="fb-info-item">
                            <span class="fb-label">Prénom</span>
                            <span class="fb-value"><?php echo esc_html($user_info['prenom']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Nom</span>
                            <span class="fb-value"><?php echo esc_html($user_info['nom']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Nom d'épouse</span>
                            <span class="fb-value"><?php echo esc_html($user_info['nom_epouse']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Email</span>
                            <span class="fb-value"><?php echo esc_html($user_info['email']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Téléphone</span>
                            <span class="fb-value"><?php echo esc_html($user_info['telephone']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Date de naissance</span>
                            <span class="fb-value"><?php echo esc_html($user_info['date_naissance']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Lieu de naissance</span>
                            <span class="fb-value"><?php echo esc_html($user_info['lieu_naissance']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Situation familiale</span>
                            <span class="fb-value"><?php echo esc_html($user_info['situation_familiale']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Spécialité</span>
                            <span class="fb-value"><?php echo esc_html($user_info['specialite']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Mode d'exercice</span>
                            <span class="fb-value"><?php echo esc_html($user_info['mode_exercice']); ?></span>
                        </div>
                        <div class="fb-info-item full-width">
                            <span class="fb-label">Adresse</span>
                            <span class="fb-value"><?php echo esc_html($user_info['adresse_1']); ?></span>
                        </div>
                        <?php if (!empty($user_info['adresse_2'])): ?>
                        <div class="fb-info-item full-width">
                            <span class="fb-label">Complément d'adresse</span>
                            <span class="fb-value"><?php echo esc_html($user_info['adresse_2']); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="fb-info-item">
                            <span class="fb-label">Code postal</span>
                            <span class="fb-value"><?php echo esc_html($user_info['code_postal']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Pays</span>
                            <span class="fb-value"><?php echo esc_html($user_info['pays']); ?></span>
                        </div>
                        <div class="fb-info-item">
                            <span class="fb-label">Inscrit le</span>
                            <span class="fb-value"><?php echo esc_html($user_info['created_at']); ?></span>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="fb-no-data">ℹ️ Aucune information personnelle trouvée.</div>
                <?php endif; ?>
            </div>
            
            <!-- DIPLÔMES -->
            <div class="fb-section">
                <div class="fb-header">
                    <h2>🎓 Vos Diplômes</h2>
                </div>
                
                <?php if (!empty($diplomes)): ?>
                    <div class="diplomes-grid">
                        <?php foreach ($diplomes as $index => $diplome): ?>
                            <?php if (!empty($diplome['titre']) || !empty($diplome['libelle'])): ?>
                            <div class="diplome-card">
                                <div class="diplome-content">
                                    <div class="diplome-left">
                                        <?php if (!empty($diplome['fichier'])): ?>
                                            <div class="diplome-thumbnail">
                                                <a href="<?php echo esc_url($diplome['fichier']); ?>" target="_blank" class="diplome-link">
                                                    <?php 
                                                    $ext = pathinfo($diplome['fichier'], PATHINFO_EXTENSION);
                                                    if (in_array(strtolower($ext), array('jpg', 'jpeg', 'png', 'gif', 'webp'))): 
                                                    ?>
                                                        <img src="<?php echo esc_url($diplome['fichier']); ?>" alt="Diplôme">
                                                    <?php else: ?>
                                                        <div class="pdf-icon">
                                                            <span>📄</span>
                                                            <small>PDF</small>
                                                        </div>
                                                    <?php endif; ?>
                                                </a>
                                            </div>
                                        <?php else: ?>
                                            <div class="diplome-thumbnail no-file">
                                                <span>📜</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="diplome-right">
                                        <h3 class="diplome-titre">
                                            <?php echo esc_html($diplome['titre'] ?: 'Diplôme #' . ($index + 1)); ?>
                                        </h3>
                                        
                                        <div class="diplome-details">
                                            <?php if (!empty($diplome['date_obtention'])): ?>
                                            <div class="diplome-detail">
                                                <span class="detail-icon">📅</span>
                                                <span class="detail-label">Date d'obtention:</span>
                                                <span class="detail-value"><?php echo esc_html($diplome['date_obtention']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($diplome['libelle'])): ?>
                                            <div class="diplome-detail">
                                                <span class="detail-icon">🔖</span>
                                                <span class="detail-label">Libellé:</span>
                                                <span class="detail-value"><?php echo esc_html($diplome['libelle']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($diplome['libelle_date'])): ?>
                                            <div class="diplome-detail">
                                                <span class="detail-icon">📆</span>
                                                <span class="detail-label">Date libellé:</span>
                                                <span class="detail-value"><?php echo esc_html($diplome['libelle_date']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php if (!empty($diplome['fichier'])): ?>
                                        <div class="diplome-actions">
                                            <a href="<?php echo esc_url($diplome['fichier']); ?>" target="_blank" class="btn-view">
                                                👁️ Voir
                                            </a>
                                            <a href="<?php echo esc_url($diplome['fichier']); ?>" download class="btn-download">
                                                💾 Télécharger
                                            </a>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="fb-footer">
                        <p>Total : <strong><?php echo count(array_filter($diplomes, function($d) { return !empty($d['titre']) || !empty($d['libelle']); })); ?> diplôme(s)</strong></p>
                    </div>
                <?php else: ?>
                    <div class="fb-no-data">ℹ️ Aucun diplôme enregistré.</div>
                <?php endif; ?>
            </div>
            
            <!-- MESSAGES -->
            <div class="fb-section">
                <div class="fb-header">
                    <h2>📧 Vos Messages</h2>
                </div>
                
                <?php if (!empty($messages)): ?>
                    <div class="fb-table-container">
                        <table class="fb-table">
                            <thead>
                                <tr>
                                    <th>Nom</th>
                                    <th>Sujet</th>
                                    <th>Commentaire</th>
                                    <th>Date</th>
                                    <th>Statut</th>
                                    <th>Formulaire</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($messages as $msg): ?>
                                <tr>
                                    <td><?php echo esc_html($msg['name']); ?></td>
                                    <td><?php echo esc_html($msg['subject']); ?></td>
                                    <td><?php echo esc_html(substr($msg['comment'], 0, 50)); ?>...</td>
                                    <td><?php echo esc_html($msg['created_at']); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo $msg['status']; ?>">
                                            <?php echo esc_html($msg['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo esc_html($msg['form_name']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="fb-footer">
                        <p>Total : <strong><?php echo count($messages); ?> message(s)</strong></p>
                    </div>
                <?php else: ?>
                    <div class="fb-no-data">ℹ️ Aucun message trouvé.</div>
                <?php endif; ?>
            </div>
            
        </div>
        
        <?php
        return ob_get_clean();
    }
    
    /**
     * AJOUTER CSS ET JAVASCRIPT
     */
    public function add_scripts() {
        ?>
        <style>
        /* ========== FORMULAIRE DE CONNEXION ========== */
        #firebase-login-box {
            max-width: 450px;
            margin: 40px auto;
            padding: 45px 40px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        
        #firebase-login-box h3 {
            margin: 0 0 35px 0;
            text-align: center;
            font-size: 28px;
            color: #fff;
            font-weight: 700;
        }
        
        .fb-field {
            margin-bottom: 25px;
        }
        
        .fb-field label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            color: #fff;
            font-weight: 600;
        }
        
        .fb-field input {
            width: 100%;
            padding: 15px 18px;
            border: none;
            border-radius: 12px;
            font-size: 15px;
            box-sizing: border-box;
            background: rgba(255,255,255,0.95);
            transition: all 0.3s ease;
        }
        
        .fb-field input:focus {
            outline: none;
            background: #fff;
            transform: translateY(-2px);
        }
        
        #fb-submit {
            width: 100%;
            padding: 16px;
            background: #2E3F7C;
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 15px;
            transition: all 0.3s ease;
        }
        
        #fb-submit:hover {
            background: #253164;
            transform: translateY(-3px);
        }
        
        #fb-submit:disabled {
            background: #999;
            cursor: not-allowed;
        }
        
        #fb-message {
            padding: 14px;
            margin: 20px 0;
            border-radius: 12px;
            font-size: 14px;
            text-align: center;
            display: none;
            font-weight: 600;
        }
        
        #fb-message.error {
            background: rgba(255,255,255,0.95);
            color: #c62828;
            display: block;
        }
        
        #fb-message.success {
            background: rgba(255,255,255,0.95);
            color: #2e7d32;
            display: block;
        }
        
        /* ========== DONNÉES UTILISATEUR ========== */
        #firebase-user-data {
            max-width: 1200px;
            margin: 40px auto;
            padding: 20px;
        }
        
        .fb-section {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 40px;
            padding: 35px;
            transition: transform 0.3s ease;
        }
        
        .fb-section:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        
        .fb-header {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #2E3F7C;
        }
        
        .fb-header h2 {
            margin: 0;
            color: #2E3F7C;
            font-size: 28px;
            font-weight: 700;
        }
        
        .fb-info-grid {
            display
         }

         /* _______________________________________________________________________ */
        .fb-info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        
        .fb-info-item {
            display: flex;
            flex-direction: column;
            padding: 18px;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            border-radius: 12px;
            border-left: 5px solid #2E3F7C;
            transition: all 0.3s ease;
        }
        
        .fb-info-item:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .fb-info-item.full-width {
            grid-column: 1 / -1;
        }
        
        .fb-label {
            font-size: 11px;
            color: #555;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        
        .fb-value {
            font-size: 16px;
            color: #1a1a1a;
            font-weight: 500;
        }
        
        /* ========== DIPLÔMES ========== */
        .diplomes-grid {
            display: grid;
            gap: 25px;
        }
        
        .diplome-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            border-radius: 16px;
            padding: 25px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s ease;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .diplome-card:hover {
            border-color: #2E3F7C;
            box-shadow: 0 8px 25px rgba(46, 63, 124, 0.15);
            transform: translateY(-3px);
        }
        
        .diplome-content {
            display: flex;
            gap: 25px;
        }
        
        .diplome-left {
            flex-shrink: 0;
        }
        
        .diplome-thumbnail {
            width: 150px;
            height: 150px;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            background: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.3s ease;
        }
        
        .diplome-thumbnail:hover {
            transform: scale(1.05);
        }
        
        .diplome-thumbnail img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }
        
        .diplome-thumbnail:hover img {
            transform: scale(1.1);
        }
        
        .diplome-thumbnail.no-file {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-size: 60px;
        }
        
        .pdf-icon {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            color: #d32f2f;
            font-size: 60px;
        }
        
        .pdf-icon small {
            font-size: 14px;
            font-weight: 700;
            color: #333;
        }
        
        .diplome-link {
            display: block;
            width: 100%;
            height: 100%;
            text-decoration: none;
        }
        
        .diplome-right {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .diplome-titre {
            margin: 0;
            font-size: 22px;
            color: #2E3F7C;
            font-weight: 700;
            border-bottom: 2px solid #2E3F7C;
            padding-bottom: 10px;
        }
        
        .diplome-details {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        
        .diplome-detail {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 3px solid #667eea;
        }
        
        .detail-icon {
            font-size: 20px;
            flex-shrink: 0;
        }
        
        .detail-label {
            font-size: 13px;
            color: #666;
            font-weight: 600;
            min-width: 140px;
        }
        
        .detail-value {
            font-size: 15px;
            color: #1a1a1a;
            font-weight: 500;
        }
        
        .diplome-actions {
            display: flex;
            gap: 12px;
            margin-top: 10px;
        }
        
        .btn-view,
        .btn-download {
            flex: 1;
            padding: 12px 20px;
            border-radius: 10px;
            text-align: center;
            text-decoration: none;
            font-weight: 700;
            font-size: 14px;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .btn-view {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-view:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn-download {
            background: linear-gradient(135deg, #2E3F7C 0%, #1a2550 100%);
            color: white;
        }
        
        .btn-download:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(46, 63, 124, 0.4);
        }
        
        /* ========== MESSAGES TABLE ========== */
        .fb-table-container {
            overflow-x: auto;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .fb-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }
        
        .fb-table thead {
            background: linear-gradient(135deg, #2E3F7C 0%, #1a2550 100%);
            color: white;
        }
        
        .fb-table th {
            padding: 16px;
            text-align: left;
            font-weight: 700;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .fb-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 14px;
            color: #333;
        }
        
        .fb-table tbody tr {
            transition: all 0.2s ease;
        }
        
        .fb-table tbody tr:hover {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 50%);
            transform: scale(1.01);
        }
        
        .status-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-badge.unread {
            background: linear-gradient(135deg, #fff3cd 0%, #ffc107 100%);
            color: #856404;
        }
        
        .status-badge.read {
            background: linear-gradient(135deg, #d4edda 0%, #28a745 100%);
            color: #155724;
        }
        
        .fb-footer {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 2px solid #e0e0e0;
            text-align: center;
        }
        
        .fb-footer p {
            margin: 0;
            font-size: 16px;
            color: #555;
        }
        
        .fb-footer strong {
            color: #2E3F7C;
            font-size: 18px;
        }
        
        .fb-no-data {
            padding: 40px;
            text-align: center;
            background: #f8f9fa;
            border-radius: 8px;
            color: #666;
            font-size: 16px;
        }
        
        .fb-error {
            padding: 20px;
            background: #ffebee;
            border: 1px solid #ef5350;
            border-radius: 8px;
            color: #c62828;
            text-align: center;
        }
        
        .fb-error a {
            color: #2E3F7C;
            font-weight: 600;
            text-decoration: underline;
        }
        
        /* ========== RESPONSIVE ========== */
        @media (max-width: 768px) {
            #firebase-user-data {
                padding: 10px;
            }
            
            .fb-section {
                padding: 20px;
            }
            
            .fb-info-grid {
                grid-template-columns: 1fr;
            }
            
            .diplome-content {
                flex-direction: column;
            }
            
            .diplome-thumbnail {
                width: 100%;
                height: 200px;
            }
            
            .diplome-actions {
                flex-direction: column;
            }
            
            .fb-table {
                font-size: 12px;
            }
            
            .fb-table th,
            .fb-table td {
                padding: 8px;
            }
            
            .detail-label {
                min-width: auto;
            }
        }
        </style>
        
        <script>
        jQuery(document).ready(function($) {
            $('#firebase-login-form').on('submit', function(e) {
                e.preventDefault();
                
                var email = $('#fb-email').val();
                var password = $('#fb-password').val();
                var nonce = $('#fb-nonce').val();
                
                $('#fb-message').removeClass('error success').hide();
                $('#fb-submit').prop('disabled', true);
                $('#fb-btn-text').hide();
                $('#fb-loader').show();
                
                $.ajax({
                    url: '<?php echo admin_url('admin-ajax.php'); ?>',
                    type: 'POST',
                    data: {
                        action: 'firebase_do_login',
                        email: email,
                        password: password,
                        nonce: nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#fb-message').addClass('success').text('✅ ' + response.data.message).show();
                            setTimeout(function() {
                                window.location.href = response.data.redirect;
                            }, 500);
                        } else {
                            $('#fb-message').addClass('error').text('❌ ' + response.data.message).show();
                            $('#fb-submit').prop('disabled', false);
                            $('#fb-btn-text').show();
                            $('#fb-loader').hide();
                        }
                    },
                    error: function() {
                        $('#fb-message').addClass('error').text('❌ Erreur de connexion').show();
                        $('#fb-submit').prop('disabled', false);
                        $('#fb-btn-text').show();
                        $('#fb-loader').hide();
                    }
                });
            });
        });
        </script>
        <?php
    }
}

// Démarrer les sessions
if (!session_id()) {
    session_start();
}

// Initialiser le plugin
new Firebase_Login_Complete();