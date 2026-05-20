<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — mail/SendConfirmation.php                   ║
 * ║  Email de confirmation d'inscription                        ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : 🔴 À compléter — Partie 2.1
 *
 * APPELÉ DEPUIS : events/register.php après inscription réussie
 *
 * À IMPLÉMENTER :
 *   🔴  Charger le template HTML (mail/templates/confirmation.html)
 *   🔴  Remplacer les placeholders par les vraies données
 *   🔴  Envoyer l'email avec PHPMailer
 *   🔴  Retourner true/false selon le résultat
 *   🔴  Logger les erreurs avec logMailError() si l'envoi échoue
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../pdf/ticket.php';

class SendConfirmation
{
    public static string $lastError = '';

    /**
     * Envoie l'email de confirmation d'inscription.
     *
     * @param  PDO    $pdo
     * @param  array  $event   Données de l'événement (depuis la BD)
     * @param  string $name    Nom du participant
     * @param  string $email   Email du participant
     * @param  string $token   Token unique de désinscription
     * @return bool            true si envoi réussi, false sinon
     */
    public static function send(PDO $pdo, array $event, string $name, string $email, string $token): bool
    {
        self::$lastError = '';
        // ════════════════════════════════════════════════════════════════
        // TODO 2.1.A — Charger et personnaliser le template HTML
        // ════════════════════════════════════════════════════════════════
        //
        // Le template est dans mail/templates/confirmation.html
        // Il contient des placeholders de la forme {{PLACEHOLDER}}
        //
        // Exemple de remplacement :
        //   $html = file_get_contents(__DIR__ . '/templates/confirmation.html');
        //   $html = str_replace('{{PARTICIPANT_NAME}}', htmlspecialchars($name), $html);
        //   $html = str_replace('{{EVENT_TITLE}}',      htmlspecialchars($event['title']), $html);
        //   ... etc.
        //
        // Placeholders disponibles dans le template :
        //   {{PARTICIPANT_NAME}}   — nom du participant
        //   {{EVENT_TITLE}}        — titre de l'événement
        //   {{EVENT_DATE}}         — date formatée en français
        //   {{EVENT_LOCATION}}     — lieu
        //   {{UNSUBSCRIBE_LINK}}   — lien de désinscription complet avec token
        //   {{TICKET_LINK}}        — lien de téléchargement du ticket PDF
        //   {{YEAR}}               — année courante (pied de page)


        // ════════════════════════════════════════════════════════════════
        // TODO 2.1.B — Envoyer avec PHPMailer
        // ════════════════════════════════════════════════════════════════
        //
        // try {
        //     $mail = createMailer();
        //     $mail->addAddress($email, $name);
        //     $mail->Subject = 'Votre inscription — ' . $event['title'];
        //     $mail->Body    = $html;
        //     $mail->AltBody = strip_tags($html); // version texte brut
        //
        //     // TODO 3.1 — Attacher le ticket PDF généré
        //     // $pdfPath = generateTicketPDF($pdo, $registrationId, $token, 'F', $tempPath);
        //     // $mail->addAttachment($pdfPath, 'ticket_' . $event['id'] . '.pdf');
        //
        //     $mail->send();
        //     return true;
        //
        // } catch (\PHPMailer\PHPMailer\Exception $e) {
        //     logMailError($pdo, 'confirmation', $email, $e->getMessage());
        //     return false;
        // }

        $templatePath = __DIR__ . '/templates/confirmation.html';
        $html = file_exists($templatePath)
            ? file_get_contents($templatePath)
            : '<h2>Confirmation inscription</h2><p>Bonjour {{PARTICIPANT_NAME}}, votre inscription a {{EVENT_TITLE}} est confirmee.</p><p><a href="{{TICKET_LINK}}">Ticket PDF</a></p>';

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/eventhub_mvp/events/register.php'), '/\\');
        $appBase = preg_replace('#/events$#', '', $basePath);

        $registrationIdStmt = $pdo->prepare(
            'SELECT id FROM registrations WHERE event_id = :event_id AND email = :email AND token = :token LIMIT 1'
        );
        $registrationIdStmt->execute([
            ':event_id' => $event['id'],
            ':email' => $email,
            ':token' => $token,
        ]);
        $registrationId = (int)$registrationIdStmt->fetchColumn();

        $ticketLink = $scheme . '://' . $host . $appBase . '/pdf/ticket.php?registration_id=' . $registrationId . '&token=' . urlencode($token);
        $unsubscribeLink = $scheme . '://' . $host . $appBase . '/unsubscribe.php?token=' . urlencode($token);

        $replacements = [
            '{{PARTICIPANT_NAME}}' => htmlspecialchars($name),
            '{{EVENT_TITLE}}' => htmlspecialchars($event['title']),
            '{{EVENT_DATE}}' => date('d/m/Y H:i', strtotime($event['event_date'])),
            '{{EVENT_LOCATION}}' => htmlspecialchars($event['location']),
            '{{TICKET_LINK}}' => $ticketLink,
            '{{UNSUBSCRIBE_LINK}}' => $unsubscribeLink,
            '{{YEAR}}' => date('Y'),
        ];
        $html = str_replace(array_keys($replacements), array_values($replacements), $html);

        $tempPdf = sys_get_temp_dir() . '/ticket_' . $registrationId . '_' . time() . '.pdf';
        generateTicketPDF($pdo, $registrationId, $token, 'F', $tempPdf);
        if (!file_exists($tempPdf) || filesize($tempPdf) === 0) {
            self::$lastError = 'Ticket PDF was not generated.';
            logMailError($pdo, 'confirmation', defined('MAIL_RECEIVER') && MAIL_RECEIVER !== '' ? MAIL_RECEIVER : $email, self::$lastError);
            return false;
        }

        try {
            $mail = createMailer();
            $recipientEmail = defined('MAIL_RECEIVER') && MAIL_RECEIVER !== '' ? MAIL_RECEIVER : $email;
            $mail->addAddress($recipientEmail, $name);
            $mail->Subject = 'Votre inscription - ' . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);
            $mail->addAttachment($tempPdf, 'ticket_' . $event['id'] . '.pdf');
            $mail->send();

            $stmt = $pdo->prepare(
                'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
                 VALUES (:type, :recipient, :event_id, NULL, NOW())'
            );
            $stmt->execute([
                ':type' => 'confirmation',
                ':recipient' => $recipientEmail,
                ':event_id' => $event['id'],
            ]);

            @unlink($tempPdf);
            return true;
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            @unlink($tempPdf);
            self::$lastError = $e->getMessage();
            logMailError($pdo, 'confirmation', $recipientEmail ?? $email, $e->getMessage());
            return false;
        }
    }
}
