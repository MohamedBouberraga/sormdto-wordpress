<?php
/**
 * Plugin Name: Formulaire Dentiste Firebase Pro
 * Description: Formulaire stylé pour chirurgien dentiste, envoi sécurisé vers Firebase Auth + Firestore.
 * Version: 1.1
 * Author: mohamed bouberraga
 */

if (!defined('ABSPATH')) exit;

// CONFIGURATION
define('FIREBASE_API_KEY', 'AIzaSyA5tiFnUgAoUpuMpzSs5ayDPBTBmSJ0WBg');
define('FIREBASE_PROJECT_ID', "mon-site-wordpress-443ef");
define('FIREBASE_AUTH_DOMAIN', "mon-site-wordpress-443ef.firebaseapp.com");
define('FIRESTORE_COLLECTION', 'users');

class Formulaire_Dentiste_Firebase_Pro {

    public function __construct() {
        add_shortcode('formulaire_dentiste_firebase_pro', array($this, 'afficher_formulaire'));
        add_action('init', array($this, 'traiter_formulaire'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
    }

    // CSS moderne et responsive
    public function enqueue_styles() {
        wp_register_style('fd_firebase_css', false);
        wp_enqueue_style('fd_firebase_css');
        $custom_css = "
        .fd-form-wrap {max-width:700px;margin:auto;background:#fff;padding:30px 25px 20px 25px;border-radius:16px;box-shadow:0 4px 24px #d0e6f7;}
        .fd-form-wrap h2 {text-align:center;color:#2196F3;margin-bottom:24px;}
        .fd-form-row {display:flex;gap:16px;}
        .fd-form-col {flex:1;}
        .fd-form-group {margin-bottom:18px;}
        .fd-form-group label {font-weight:600;display:block;margin-bottom:6px;}
        .fd-form-group input, .fd-form-group select {width:100%;padding:10px 12px;border:1px solid #bcdffb;border-radius:6px;font-size:16px;}
        .fd-form-group input[type='file'] {padding:0;}
        .fd-form-group input:focus, .fd-form-group select:focus {outline:2px solid #2196F3;}
        .fd-form-btn {background:#2196F3;color:#fff;padding:12px 0;border:none;border-radius:6px;font-size:18px;width:100%;font-weight:700;cursor:pointer;transition:background 0.2s;}
        .fd-form-btn:hover {background:#1769aa;}
        @media (max-width:600px) {.fd-form-row {flex-direction:column;gap:0;}}
        .fd-form-success {background:#e6f9e6;color:#219653;padding:14px 18px;border-radius:6px;margin-bottom:18px;text-align:center;}
        ";
        wp_add_inline_style('fd_firebase_css', $custom_css);
    }

    // Affichage du formulaire
    public function afficher_formulaire() {
        ob_start();
        if (isset($_GET['fd_success'])) {
            echo '<div class="fd-form-success">Inscription réussie ! Vos données ont été enregistrées.</div>';
        }
        ?>
        <form class="fd-form-wrap" method="post" enctype="multipart/form-data" id="fd-firebase-form">
            <h2>Inscription Chirurgien Dentiste</h2>
            <div class="fd-form-row">
                <div class="fd-form-col fd-form-group">
                    <label>Nom</label>
                    <input type="text" name="fd_nom" required>
                </div>
                <div class="fd-form-col fd-form-group">
                    <label>Prénom</label>
                    <input type="text" name="fd_prenom" required>
                </div>
            </div>
            <div class="fd-form-row">
                <div class="fd-form-col fd-form-group">
                    <label>Date de naissance</label>
                    <input type="date" name="fd_date_naissance" required>
                </div>
                <div class="fd-form-col fd-form-group">
                    <label>Lieu de naissance</label>
                    <input type="text" name="fd_lieu_naissance" required>
                </div>
            </div>
            <div class="fd-form-group">
                <label>Situation familiale</label>
                <select name="fd_situation_familiale" required>
                    <option value="célibataire">Célibataire</option>
                    <option value="marié">Marié</option>
                </select>
            </div>
            <div class="fd-form-group">
                <label>Nom d'épouse (si marié)</label>
                <input type="text" name="fd_nom_epouse">
            </div>
            <div class="fd-form-group">
                <label>Adresse locale 1</label>
                <input type="text" name="fd_adresse1" required>
            </div>
            <div class="fd-form-group">
                <label>Adresse locale 2</label>
                <input type="text" name="fd_adresse2">
            </div>
            <div class="fd-form-row">
                <div class="fd-form-col fd-form-group">
                    <label>Code postal</label>
                    <input type="text" name="fd_code_postal" required>
                </div>
                <div class="fd-form-col fd-form-group">
                    <label>Pays</label>
                    <select name="fd_pays" required>
                        <?php
                        $pays = ["Algérie","France","Maroc","Tunisie","Espagne","Italie","Allemagne","Canada","USA","Royaume-Uni","Turquie","Russie","Chine","Japon","Brésil","Sénégal","Cameroun","Egypte","Afrique du Sud","Autre"];
                        foreach($pays as $p) echo "<option value=\"$p\">$p</option>";
                        ?>
                    </select>
                </div>
            </div>
            <div class="fd-form-group">
                <label>Spécialité</label>
                <select name="fd_specialite" required>
                    <?php
                    $specialites = ["Chirurgie buccale","Orthodontie","Parodontologie","Prothèse dentaire","Odontologie pédiatrique","Radiologie dentaire","Médecine bucco-dentaire","Autre"];
                    foreach($specialites as $s) echo "<option value=\"$s\">$s</option>";
                    ?>
                </select>
            </div>
            <div class="fd-form-group">
                <label>Mode d'exercice</label>
                <select name="fd_mode_exercice" required>
                    <option value="privé">Privé</option>
                    <option value="public">Public</option>
                    <option value="parapublic">Parapublic</option>
                </select>
            </div>
            <div class="fd-form-group">
                <label>Numéro de téléphone</label>
                <input type="text" name="fd_telephone" required>
            </div>
            <div class="fd-form-group">
                <label>Adresse mail</label>
                <input type="email" name="fd_adresse_mail" required>
            </div>
            <hr>
            <h3 style="color:#1769aa;">Diplôme 1 (obligatoire)</h3>
            <div class="fd-form-row">
                <div class="fd-form-col fd-form-group">
                    <label>Titre et grade</label>
                    <input type="text" name="fd_diplome1_titre" required>
                </div>
                <div class="fd-form-col fd-form-group">
                    <label>Date d'obtention</label>
                    <input type="date" name="fd_diplome1_date" required>
                </div>
            </div>
            <div class="fd-form-group">
                <label>Libellé diplôme</label>
                <input type="text" name="fd_diplome1_libelle" required>
            </div>
            <div class="fd-form-group">
                <label>Date libellé diplôme</label>
                <input type="date" name="fd_diplome1_libelle_date" required>
            </div>
            <div class="fd-form-group">
                <label>Fichier diplôme (PDF ou image)</label>
                <input type="file" name="fd_diplome1_fichier" accept=".pdf,image/*" required>
            </div>
            <hr>
            <h3 style="color:#1769aa;">Diplôme 2 (optionnel)</h3>
            <div class="fd-form-row">
                <div class="fd-form-col fd-form-group">
                    <label>Titre et grade</label>
                    <input type="text" name="fd_diplome2_titre">
                </div>
                <div class="fd-form-col fd-form-group">
                    <label>Date d'obtention</label>
                    <input type="date" name="fd_diplome2_date">
                </div>
            </div>
            <div class="fd-form-group">
                <label>Libellé diplôme</label>
                <input type="text" name="fd_diplome2_libelle">
            </div>
            <div class="fd-form-group">
                <label>Date libellé diplôme</label>
                <input type="date" name="fd_diplome2_libelle_date">
            </div>
            <div class="fd-form-group">
                <label>Fichier diplôme (PDF ou image)</label>
                <input type="file" name="fd_diplome2_fichier" accept=".pdf,image/*">
            </div>
            <hr>
            <h3 style="color:#1769aa;">Diplôme 3 (optionnel)</h3>
            <div class="fd-form-row">
                <div class="fd-form-col fd-form-group">
                    <label>Titre et grade</label>
                    <input type="text" name="fd_diplome3_titre">
                </div>
                <div class="fd-form-col fd-form-group">
                    <label>Date d'obtention</label>
                    <input type="date" name="fd_diplome3_date">
                </div>
            </div>
            <div class="fd-form-group">
                <label>Libellé diplôme</label>
                <input type="text" name="fd_diplome3_libelle">
            </div>
            <div class="fd-form-group">
                <label>Date libellé diplôme</label>
                <input type="date" name="fd_diplome3_libelle_date">
            </div>
            <div class="fd-form-group">
                <label>Fichier diplôme (PDF ou image)</label>
                <input type="file" name="fd_diplome3_fichier" accept=".pdf,image/*">
            </div>
            <hr>
            <div class="fd-form-group">
                <label>Email de connexion</label>
                <input type="email" name="fd_email" required>
            </div>
            <div class="fd-form-group">
                <label>Mot de passe</label>
                <input type="password" name="fd_password" required>
            </div>
            <button class="fd-form-btn" type="submit" name="fd_submit">S'inscrire</button>
        </form>
        <script>
        // Réinitialiser le formulaire après soumission réussie
        if(window.location.search.includes('fd_success')) {
            document.addEventListener('DOMContentLoaded', function() {
                document.getElementById('fd-firebase-form').reset();
            });
        }
        </script>
        <?php
        return ob_get_clean();
    }

    // Traitement du formulaire
    public function traiter_formulaire() {
        if (isset($_POST['fd_submit'])) {
            // Sécuriser et récupérer les données
            $data = array(
                'nom' => sanitize_text_field($_POST['fd_nom']),
                'prenom' => sanitize_text_field($_POST['fd_prenom']),
                'date_naissance' => sanitize_text_field($_POST['fd_date_naissance']),
                'lieu_naissance' => sanitize_text_field($_POST['fd_lieu_naissance']),
                'situation_familiale' => sanitize_text_field($_POST['fd_situation_familiale']),
                'nom_epouse' => sanitize_text_field($_POST['fd_nom_epouse']),
                'adresse1' => sanitize_text_field($_POST['fd_adresse1']),
                'adresse2' => sanitize_text_field($_POST['fd_adresse2']),
                'code_postal' => sanitize_text_field($_POST['fd_code_postal']),
                'pays' => sanitize_text_field($_POST['fd_pays']),
                'specialite' => sanitize_text_field($_POST['fd_specialite']),
                'mode_exercice' => sanitize_text_field($_POST['fd_mode_exercice']),
                'telephone' => sanitize_text_field($_POST['fd_telephone']),
                'adresse_mail' => sanitize_email($_POST['fd_adresse_mail']),
                'diplomes' => array()
            );
            // Diplôme 1 (obligatoire)
            $fichier1_url = '';
            if (!empty($_FILES["fd_diplome1_fichier"]['name'])) {
                $upload = wp_handle_upload($_FILES["fd_diplome1_fichier"], array('test_form' => false));
                if (isset($upload['url'])) {
                    $fichier1_url = esc_url($upload['url']);
                }
            }
            $data['diplomes'][] = array(
                'titre' => sanitize_text_field($_POST["fd_diplome1_titre"]),
                'date_obtention' => sanitize_text_field($_POST["fd_diplome1_date"]),
                'libelle' => sanitize_text_field($_POST["fd_diplome1_libelle"]),
                'libelle_date' => sanitize_text_field($_POST["fd_diplome1_libelle_date"]),
                'fichier' => $fichier1_url
            );
            // Diplôme 2 (optionnel)
            $fichier2_url = '';
            if (!empty($_FILES["fd_diplome2_fichier"]['name'])) {
                $upload = wp_handle_upload($_FILES["fd_diplome2_fichier"], array('test_form' => false));
                if (isset($upload['url'])) {
                    $fichier2_url = esc_url($upload['url']);
                }
            }
            $data['diplomes'][] = array(
                'titre' => sanitize_text_field($_POST["fd_diplome2_titre"]),
                'date_obtention' => sanitize_text_field($_POST["fd_diplome2_date"]),
                'libelle' => sanitize_text_field($_POST["fd_diplome2_libelle"]),
                'libelle_date' => sanitize_text_field($_POST["fd_diplome2_libelle_date"]),
                'fichier' => $fichier2_url
            );
            // Diplôme 3 (optionnel)
            $fichier3_url = '';
            if (!empty($_FILES["fd_diplome3_fichier"]['name'])) {
                $upload = wp_handle_upload($_FILES["fd_diplome3_fichier"], array('test_form' => false));
                if (isset($upload['url'])) {
                    $fichier3_url = esc_url($upload['url']);
                }
            }
            $data['diplomes'][] = array(
                'titre' => sanitize_text_field($_POST["fd_diplome3_titre"]),
                'date_obtention' => sanitize_text_field($_POST["fd_diplome3_date"]),
                'libelle' => sanitize_text_field($_POST["fd_diplome3_libelle"]),
                'libelle_date' => sanitize_text_field($_POST["fd_diplome3_libelle_date"]),
                'fichier' => $fichier3_url
            );
            $email = sanitize_email($_POST['fd_email']);
            $password = $_POST['fd_password'];

            // 1. Créer l'utilisateur dans Firebase Auth
            $auth_result = $this->create_firebase_user($email, $password);
            if (is_wp_error($auth_result)) {
                error_log('Firebase Auth Error: ' . $auth_result->get_error_message());
                return;
            }
            $user_id = $auth_result['localId'];

            // 2. Préparer les données pour Firestore (SANS le mot de passe)
            $data['firebase_uid'] = $user_id;
            $data['created_at'] = date('Y-m-d H:i:s');

            // 3. Enregistrer dans Firestore
            $firestore_result = $this->save_to_firestore($user_id, $data);
            if (is_wp_error($firestore_result)) {
                error_log('Firestore Error: ' . $firestore_result->get_error_message());
                return;
            }
            // Redirection pour réinitialiser le formulaire et afficher le message
            wp_redirect(add_query_arg('fd_success', '1', wp_get_referer()));
            exit;
        }
    }

    // Crée un utilisateur dans Firebase Authentication
    private function create_firebase_user($email, $password) {
        $url = 'https://identitytoolkit.googleapis.com/v1/accounts:signUp?key=' . FIREBASE_API_KEY;
        $body = json_encode(array(
            'email' => $email,
            'password' => $password,
            'returnSecureToken' => true
        ));
        $response = wp_remote_post($url, array(
            'headers' => array('Content-Type' => 'application/json'),
            'body' => $body,
            'timeout' => 15
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $error_message = isset($body['error']['message']) ? $body['error']['message'] : 'Erreur inconnue';
            return new WP_Error('firebase_auth_error', $error_message);
        }
        return $body;
    }

    // Enregistre les données dans Firestore
    private function save_to_firestore($user_id, $data) {
        $project_id = FIREBASE_PROJECT_ID;
        $collection = FIRESTORE_COLLECTION;
        $url = "https://firestore.googleapis.com/v1/projects/{$project_id}/databases/(default)/documents/{$collection}/{$user_id}";
        $firestore_data = $this->convert_to_firestore_format($data);
        $body = json_encode(array('fields' => $firestore_data));
        $response = wp_remote_request($url . '?key=' . FIREBASE_API_KEY, array(
            'method' => 'PATCH',
            'headers' => array('Content-Type' => 'application/json'),
            'body' => $body,
            'timeout' => 15
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $body = wp_remote_retrieve_body($response);
            return new WP_Error('firestore_error', 'Erreur Firestore: ' . $body);
        }
        return json_decode(wp_remote_retrieve_body($response), true);
    }

    // Convertit les données au format Firestore
    private function convert_to_firestore_format($data) {
        $firestore_data = array();
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $firestore_data[$key] = array(
                    'arrayValue' => array(
                        'values' => array_map(function($item) {
                            return array('mapValue' => array('fields' => $this->convert_to_firestore_format($item)));
                        }, $value)
                    )
                );
            } elseif (is_numeric($value) && !is_string($value)) {
                $firestore_data[$key] = array('integerValue' => (int)$value);
            } elseif (is_bool($value)) {
                $firestore_data[$key] = array('booleanValue' => $value);
            } else {
                $firestore_data[$key] = array('stringValue' => (string)$value);
            }
        }
        return $firestore_data;
    }
}

// Initialiser le plugin
new Formulaire_Dentiste_Firebase_Pro();
