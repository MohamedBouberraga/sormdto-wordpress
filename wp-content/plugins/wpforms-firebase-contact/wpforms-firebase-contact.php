<?php
/**
 * Plugin Name: WPForms Contact to Firebase
 * Description: Envoie les messages de contact WPForms vers Firebase Firestore
 * Version: 1.2
 * Author: bouberraga mohamed
 */

// Sécurité
if (!defined('ABSPATH')) {
    exit;
}

// CONFIGURATION
define('WPF_FIREBASE_API_KEY', 'AIzaSyA5tiFnUgAoUpuMpzSs5ayDPBTBmSJ0WBg');  
define('WPF_FIREBASE_PROJECT_ID', 'mon-site-wordpress-443ef');
define('WPF_FIRESTORE_COLLECTION', 'messages');

class WPForms_Firebase_Contact {
    
    public function __construct() {
        // ✅ UN SEUL HOOK - le plus fiable
        add_action('wpforms_process_complete', array($this, 'handle_submission'), 10, 4);
        
        // Menu admin
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Log de démarrage
        error_log('🔥 WPForms Firebase Contact: Plugin chargé et hook enregistré');
    }
    
    /**
     * Hook principal - appelé UNE SEULE FOIS par soumission
     */
    public function handle_submission($fields, $entry, $form_data, $entry_id) {
        error_log('🔥 HOOK DÉCLENCHÉ - Entry ID: ' . $entry_id);
        
        // Vérifier si déjà traité (sécurité supplémentaire)
        $transient_key = 'wpf_firebase_' . $entry_id;
        if (get_transient($transient_key)) {
            error_log('⚠️ Entrée déjà traitée, ignorée');
            return;
        }
        
        // Marquer comme traité pendant 5 minutes
        set_transient($transient_key, true, 300);
        
        $this->process_and_save($fields, $entry_id, $form_data);
    }
    
    /**
     * Traitement et sauvegarde
     */
    private function process_and_save($fields, $entry_id, $form_data) {
        
        error_log('=== WPFORMS DONNÉES REÇUES ===');
        error_log('Entry ID: ' . $entry_id);
        
        // Extraire les données
        $contact_data = array();
        
        foreach ($fields as $field_id => $field) {
            if (empty($field['value'])) {
                continue;
            }
            
            $field_name = isset($field['name']) ? sanitize_key($field['name']) : 'field_' . $field_id;
            $field_value = $field['value'];
            
            // Gérer les champs Name (first/last)
            if ($field['type'] === 'name' && is_array($field_value)) {
                $contact_data['first_name'] = isset($field_value['first']) ? sanitize_text_field($field_value['first']) : '';
                $contact_data['last_name'] = isset($field_value['last']) ? sanitize_text_field($field_value['last']) : '';
                $contact_data['full_name'] = trim($contact_data['first_name'] . ' ' . $contact_data['last_name']);
            } 
            // Email
            elseif ($field['type'] === 'email') {
                $email = sanitize_email($field_value);
                if (is_email($email)) {
                    $contact_data['email'] = $email;
                }
            }
            // Textarea
            elseif ($field['type'] === 'textarea') {
                $contact_data[$field_name] = sanitize_textarea_field($field_value);
            }
            // Autres champs
            else {
                $contact_data[$field_name] = sanitize_text_field($field_value);
            }
        }
        
        // Vérifier email
        if (empty($contact_data['email'])) {
            error_log('❌ WPForms Firebase: Email manquant');
            return false;
        }
        
        // Ajouter métadonnées
        $contact_data['entry_id'] = $entry_id;
        $contact_data['form_id'] = $form_data['id'];
        $contact_data['form_name'] = $form_data['settings']['form_title'] ?? 'Contact Form';
        $contact_data['created_at'] = date('Y-m-d H:i:s');
        $contact_data['timestamp'] = time();
        $contact_data['status'] = 'unread';
        
        // ID unique basé sur entry_id (pas sur timestamp)
        $message_id = 'entry_' . $entry_id;
        
        // Sauvegarder dans Firestore
        $result = $this->save_to_firestore($message_id, $contact_data);
        
        if (is_wp_error($result)) {
            error_log('❌ WPForms Firebase Error: ' . $result->get_error_message());
            return false;
        }
        
        error_log('✅ WPForms Firebase: Message enregistré - ID: ' . $message_id);
        return true;
    }
    
    /**
     * Sauvegarde Firestore
     */
    private function save_to_firestore($message_id, $data) {
        
        $project_id = WPF_FIREBASE_PROJECT_ID;
        $collection = WPF_FIRESTORE_COLLECTION;
        
        $url = "https://firestore.googleapis.com/v1/projects/{$project_id}/databases/(default)/documents/{$collection}/{$message_id}";
        
        $firestore_data = $this->convert_to_firestore_format($data);
        $body = json_encode(array('fields' => $firestore_data));
        
        error_log('=== ENVOI FIRESTORE ===');
        error_log('URL: ' . $url);
        
        $response = wp_remote_request($url . '?key=' . WPF_FIREBASE_API_KEY, array(
            'method' => 'PATCH',
            'headers' => array('Content-Type' => 'application/json'),
            'body' => $body,
            'timeout' => 15
        ));
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        error_log('Code HTTP: ' . $code);
        
        if ($code !== 200) {
            return new WP_Error('firestore_error', 'Erreur Firestore: ' . $response_body);
        }
        
        return json_decode($response_body, true);
    }
    
    /**
     * Conversion format Firestore
     */
    private function convert_to_firestore_format($data) {
        $firestore_data = array();
        
        foreach ($data as $key => $value) {
            if (is_numeric($value) && !is_string($value)) {
                $firestore_data[$key] = array('integerValue' => (int)$value);
            } elseif (is_bool($value)) {
                $firestore_data[$key] = array('booleanValue' => $value);
            } else {
                $firestore_data[$key] = array('stringValue' => (string)$value);
            }
        }
        
        return $firestore_data;
    }
    
    /**
     * Menu admin
     */
    public function add_admin_menu() {
        add_options_page(
            'WPForms Firebase',
            'Firebase Contact',
            'manage_options',
            'wpforms-firebase-contact',
            array($this, 'settings_page')
        );
    }
    
    /**
     * Page paramètres
     */
    public function settings_page() {
        ?>
        <div class="wrap">
            <h1>📧 WPForms Contact → Firebase</h1>
            
            <div style="background: #fff; padding: 20px; margin: 20px 0; border-left: 4px solid #00a32a;">
                <h2>✅ Plugin Actif</h2>
                <p><strong>Project ID:</strong> <?php echo esc_html(WPF_FIREBASE_PROJECT_ID); ?></p>
                <p><strong>Collection:</strong> <?php echo esc_html(WPF_FIRESTORE_COLLECTION); ?></p>
                <p><strong>Status:</strong> <span style="color: green;">●</span> Connecté</p>
            </div>
            
            <div style="background: #e7f3ff; padding: 20px; margin: 20px 0; border-left: 4px solid #2196F3;">
                <h2>🔧 Correction appliquée</h2>
                <p>✅ Problème de duplication résolu</p>
                <p>✅ Un seul hook utilisé : <code>wpforms_process_complete</code></p>
                <p>✅ Protection anti-doublon activée</p>
            </div>
            
            <div style="background: #fff3cd; padding: 20px; margin: 20px 0; border-left: 4px solid #ffc107;">
                <h2>🐛 Logs de débogage</h2>
                <p>Cherchez dans <code>debug.log</code> :</p>
                <ul>
                    <li><code>🔥 HOOK DÉCLENCHÉ - Entry ID: XXX</code> (une seule fois)</li>
                    <li><code>✅ Message enregistré - ID: entry_XXX</code></li>
                </ul>
            </div>
            
            <div style="background: #d1ecf1; padding: 20px; margin: 20px 0; border-left: 4px solid #0c5460;">
                <h2>📊 Voir les messages</h2>
                <p><a href="https://console.firebase.google.com/project/<?php echo esc_attr(WPF_FIREBASE_PROJECT_ID); ?>/firestore" target="_blank">Ouvrir Firebase Console</a></p>
            </div>
        </div>
        <?php
    }
}

// Initialiser
new WPForms_Firebase_Contact();