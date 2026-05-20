<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — app/Controllers/MailController.php           ║
 * ║  Contrôleur de gestion des emails (PHPMailer & logs)         ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

namespace App\Controllers;

// Inclusion manuelle des classes PHPMailer (Option B de la structure lib/)
require_once __DIR__ . '/../../lib/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../../lib/PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../../lib/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Core\Database;
use PDO;

class MailController
{
    // Configuration SMTP : Remplir ces constantes pour activer l'envoi réel
    // Si elles sont laissées vides, le système écrit l'email sous forme de fichier HTML consultable dans mvp/mail_logs/
    const SMTP_HOST       = 'smtp.gmail.com'; // Ex: smtp.gmail.com ou smtp.mailtrap.io
    const SMTP_PORT       = 587;
    const SMTP_USER       = 'tahalazar926@gmail.com'; // Ex: votre-adresse@gmail.com
    const SMTP_PASS       = 'lmvi mogj srpi pxon'; // Ex: votre-mot-de-passe
    const SMTP_FROM_NAME  = 'EventHub Pro — ENSA Marrakech';
    const SMTP_ENCRYPTION = 'tls'; // 'tls' ou 'ssl'
    const MAIL_RECEIVER   = 'walid.bouarifi@gmail.com';

    /**
     * Envoie l'email de confirmation d'inscription au participant.
     *
     * @param array  $event   Données de l'événement
     * @param string $name    Nom du participant
     * @param string $email   Email du participant
     * @param string $token   Token de désinscription
     * @param string $pdfPath Chemin local du ticket PDF généré
     * @return bool           true si réussi (ou simulé avec succès)
     */
    public static function sendConfirmation(array $event, string $name, string $email, string $token, string $pdfPath): bool
    {
        $pdo = Database::getInstance()->getConnection();
        
        // Charger le template HTML de confirmation
        $templatePath = __DIR__ . '/../../mail/templates/confirmation.html';
        if (!file_exists($templatePath)) {
            // Fallback si le dossier templates n'a pas été copié
            $templatePath = __DIR__ . '/../../mvp/eventhub_mvp/mail/templates/confirmation.html';
        }

        if (file_exists($templatePath)) {
            $html = file_get_contents($templatePath);
        } else {
            $html = "<h2>Confirmation d'inscription</h2>
                     <p>Bonjour {{PARTICIPANT_NAME}},</p>
                     <p>Votre inscription à l'événement <strong>{{EVENT_TITLE}}</strong> est confirmée.</p>
                     <p><strong>Date :</strong> {{EVENT_DATE}}<br><strong>Lieu :</strong> {{EVENT_LOCATION}}</p>
                     <p><a href='{{TICKET_LINK}}'>Télécharger mon ticket PDF</a></p>
                     <p><a href='{{UNSUBSCRIBE_LINK}}'>Se désinscrire</a></p>";
        }

        // Construction des liens dynamiques
        $proto = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/examen/mvp/public/index.php';
        $baseDir = dirname($scriptName); // /examen/mvp/public

        $unsubscribeLink = "$proto://$host$baseDir/unsubscribe?token=$token";
        $ticketLink      = "$proto://$host$baseDir/api/ticket?token=$token";

        // Remplacement des placeholders
        $html = str_replace('{{PARTICIPANT_NAME}}', htmlspecialchars($name), $html);
        $html = str_replace('{{EVENT_TITLE}}',      htmlspecialchars($event['title']), $html);
        $html = str_replace('{{EVENT_DATE}}',       self::formatDateFrench($event['event_date']), $html);
        $html = str_replace('{{EVENT_LOCATION}}',   htmlspecialchars($event['location']), $html);
        $html = str_replace('{{UNSUBSCRIBE_LINK}}', $unsubscribeLink, $html);
        $html = str_replace('{{TICKET_LINK}}',      $ticketLink, $html);
        $html = str_replace('{{YEAR}}',             date('Y'), $html);

        $subject = 'Votre inscription — ' . $event['title'];

        return self::sendMail($pdo, $email, $name, $subject, $html, (int)$event['id'], 'confirmation', $pdfPath, 'ticket_' . $event['id'] . '.pdf');
    }

    /**
     * Envoie l'alerte organisateur quand le seuil des 80% de remplissage est atteint.
     *
     * @param array  $event   Données de l'événement
     * @param string $pdfPath Chemin local du rapport PDF généré
     * @return bool           true si réussi (ou simulé avec succès)
     */
    public static function sendCapacityAlert(array $event, string $pdfPath): bool
    {
        $pdo = Database::getInstance()->getConnection();
        
        // Charger le template HTML d'alerte
        $templatePath = __DIR__ . '/../../mail/templates/alert.html';
        if (!file_exists($templatePath)) {
            $templatePath = __DIR__ . '/../../mvp/eventhub_mvp/mail/templates/alert.html';
        }

        if (file_exists($templatePath)) {
            $html = file_get_contents($templatePath);
        } else {
            $html = "<h2>🔥 Alerte de Capacité (80% atteints)</h2>
                     <p>Bonjour,</p>
                     <p>Le nombre d'inscriptions pour l'événement <strong>{{EVENT_TITLE}}</strong> a atteint ou dépassé le seuil critique de 80%.</p>
                     <p><strong>Statut :</strong> {{REGISTERED_COUNT}} inscrits / {{CAPACITY}} places disponibles.</p>
                     <p>Veuillez trouver en pièce jointe le rapport complet de l'événement au format PDF.</p>";
        }

        $registeredCount = isset($event['registered_count']) ? (int)$event['registered_count'] : 0;

        // Remplacement des placeholders
        $html = str_replace('{{EVENT_TITLE}}',      htmlspecialchars($event['title']), $html);
        $html = str_replace('{{EVENT_DATE}}',       self::formatDateFrench($event['event_date']), $html);
        $html = str_replace('{{EVENT_LOCATION}}',   htmlspecialchars($event['location']), $html);
        $html = str_replace('{{CAPACITY}}',         $event['capacity'], $html);
        $html = str_replace('{{REGISTERED_COUNT}}', $registeredCount, $html);
        $html = str_replace('{{PERCENT}}',          round(($registeredCount / $event['capacity']) * 100), $html);
        $html = str_replace('{{YEAR}}',             date('Y'), $html);

        $subject = '🔥 Alerte Capacité (80%) — ' . $event['title'];

        return self::sendMail($pdo, $event['organizer_email'], 'Organisateur', $subject, $html, (int)$event['id'], 'capacity_alert', $pdfPath, 'rapport_evenement_' . $event['id'] . '.pdf');
    }

    /**
     * Centralise l'envoi d'email réel avec PHPMailer, ou écrit un log HTML si non configuré.
     */
    private static function sendMail(PDO $pdo, string $to, string $toName, string $subject, string $html, int $eventId, string $type, string $attachmentPath = '', string $attachmentName = ''): bool
    {
        // Mode Simulation locale si pas de configuration SMTP
        if (empty(self::SMTP_HOST) || empty(self::SMTP_USER)) {
            return self::simulateMail($pdo, $to, $toName, $subject, $html, $eventId, $type, $attachmentPath, $attachmentName);
        }

        try {
            $mail = new PHPMailer(true);

            // Configuration serveur SMTP
            $mail->isSMTP();
            $mail->Host       = self::SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = self::SMTP_USER;
            $mail->Password   = self::SMTP_PASS;
            $mail->SMTPSecure = self::SMTP_ENCRYPTION;
            $mail->Port       = self::SMTP_PORT;
            $mail->CharSet    = 'UTF-8';

            // Expéditeur et destinataire
            $mail->setFrom(self::SMTP_USER, self::SMTP_FROM_NAME);
            $recipient = self::MAIL_RECEIVER !== '' ? self::MAIL_RECEIVER : $to;
            $mail->addAddress($recipient, $toName);
            $mail->isHTML(true);

            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = strip_tags($html);

            // Ajout de la pièce jointe
            if (!empty($attachmentPath)) {
                if (!file_exists($attachmentPath) || filesize($attachmentPath) === 0) {
                    throw new Exception('Attachment file was not generated: ' . $attachmentPath);
                }
                $mail->addAttachment($attachmentPath, $attachmentName);
            }

            $mail->send();
            
            // Log succès dans la base de données
            self::logMailInDb($pdo, $type, $recipient, $eventId, null);
            return true;

        } catch (Exception $e) {
            error_log('[EventHub PHPMailer Exception] ' . $e->getMessage());
            
            // Log de l'erreur en base de données
            self::logMailInDb($pdo, $type, $to, $eventId, $e->getMessage());

            // En cas d'erreur de serveur SMTP, on bascule de manière transparente sur la simulation locale
            // pour garantir le fonctionnement fluide de l'application pendant les tests.
            return self::simulateMail($pdo, $to, $toName, $subject, $html, $eventId, $type, $attachmentPath, $attachmentName);
        }
    }

    /**
     * Enregistre l'email simulé sous forme de fichier HTML local téléchargeable.
     */
    private static function simulateMail(PDO $pdo, string $to, string $toName, string $subject, string $html, int $eventId, string $type, string $attachmentPath = '', string $attachmentName = ''): bool
    {
        $logDir = __DIR__ . '/../../mail_logs';
        if (!file_exists($logDir)) {
            mkdir($logDir, 0777, true);
        }

        $safeSubject = preg_replace('/[^a-zA-Z0-9_-]/', '_', $subject);
        $filename = "mail_{$type}_" . date('Ymd_His') . "_{$safeSubject}.html";
        $filePath = "$logDir/$filename";

        // Métadonnées HTML d'inspection locale
        $headerLog = "<div style='background:#f1f5f9; border:1px solid #cbd5e1; padding:15px; font-family:sans-serif; margin-bottom:20px; border-radius:8px;'>
                        <h4 style='margin:0 0 10px 0; color:#1e293b;'>ℹ️ [Simulation Mailer] Envoi d'email intercepté</h4>
                        <table style='width:100%; border-collapse:collapse; font-size:13px; color:#475569;'>
                            <tr><td style='width:100px; font-weight:bold; padding:3px 0;'>Expéditeur :</td><td>" . htmlspecialchars(self::SMTP_FROM_NAME) . "</td></tr>
                            <tr><td style='font-weight:bold; padding:3px 0;'>Destinataire :</td><td><strong>" . htmlspecialchars($toName) . "</strong> &lt;" . htmlspecialchars($to) . "&gt;</td></tr>
                            <tr><td style='font-weight:bold; padding:3px 0;'>Sujet :</td><td>" . htmlspecialchars($subject) . "</td></tr>
                            <tr><td style='font-weight:bold; padding:3px 0;'>Date :</td><td>" . date('d/m/Y H:i:s') . "</td></tr>";

        if (!empty($attachmentPath) && file_exists($attachmentPath)) {
            // Copie de la pièce jointe dans le dossier de log pour pouvoir la télécharger
            $destAttach = "$logDir/attachment_" . time() . "_" . $attachmentName;
            copy($attachmentPath, $destAttach);
            $headerLog .= "<tr><td style='font-weight:bold; padding:3px 0; color:#b91c1c;'>Pièce jointe :</td><td><a href='" . basename($destAttach) . "' download style='color:#2563eb; font-weight:bold; text-decoration:underline;'>$attachmentName (Télécharger)</a></td></tr>";
        }

        $headerLog .= "</table></div>";

        $fullContent = $headerLog . $html;

        file_put_contents($filePath, $fullContent);

        // Log sans erreur dans la BD
        self::logMailInDb($pdo, $type, $to, $eventId, null);
        return true;
    }

    /**
     * Enregistre l'envoi (ou l'erreur) en base de données.
     */
    private static function logMailInDb(PDO $pdo, string $type, string $to, int $eventId, ?string $errorMessage): void
    {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
                 VALUES (:type, :to, :event_id, :error, NOW())'
            );
            $stmt->execute([
                ':type'     => ($type === 'confirmation') ? 'confirmation' : 'capacity_alert',
                ':to'       => $to,
                ':event_id' => $eventId,
                ':error'    => $errorMessage,
            ]);
        } catch (\PDOException $e) {
            error_log('[EventHub] logMailInDb failed: ' . $e->getMessage());
        }
    }

    /**
     * Formate une date en français lisible (ex: "samedi 20 septembre 2025 à 09h00")
     */
    private static function formatDateFrench(string $dateStr): string
    {
        $days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $months = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        
        $timestamp = strtotime($dateStr);
        if (!$timestamp) return $dateStr;

        $w = date('w', $timestamp);
        $d = date('j', $timestamp);
        $m = date('n', $timestamp);
        $y = date('Y', $timestamp);
        $h = date('H', $timestamp);
        $i = date('i', $timestamp);
        
        return sprintf('%s %d %s %d à %sh%s', $days[$w], $d, $months[$m], $y, $h, $i);
    }
}
