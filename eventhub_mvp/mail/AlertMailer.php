<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — mail/AlertMailer.php                        ║
 * ║  Email d'alerte organisateur (seuil 80%)                    ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : 🔴 À compléter — Partie 2.2
 *
 * APPELÉ DEPUIS : events/register.php quand taux >= 80%
 *
 * QUESTION DE CONCEPTION (à répondre dans CHOIX_TECHNIQUES.md) :
 *   Comment éviter d'envoyer cet email plusieurs fois pour le même
 *   événement quand plusieurs personnes s'inscrivent rapidement ?
 *   Implémentez votre solution dans sendCapacityAlert() et commentez-la.
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../pdf/report.php';

class AlertMailer
{
    public static string $lastError = '';

    /**
     * Envoie l'email d'alerte de capacité à l'organisateur.
     *
     * @param  PDO   $pdo
     * @param  array $event   Données complètes de l'événement
     * @return bool
     */
    public static function sendCapacityAlert(PDO $pdo, array $event): bool
    {
        self::$lastError = '';
        // ════════════════════════════════════════════════════════════════
        // TODO 2.2.A — Vérifier si l'alerte a déjà été envoyée
        // ════════════════════════════════════════════════════════════════
        //
        // QUESTION DE CONCEPTION : plusieurs approches sont valides.
        // Choisissez-en une, implémentez-la, et justifiez-la ici.
        //
        // Approche 1 — Colonne en base de données :
        //   Vérifier events.alert_sent = 1
        //   Si déjà envoyé → return false (sans envoyer)
        //
        // Approche 2 — Table mail_logs :
        //   Vérifier si un log de type 'capacity_alert' existe pour cet event_id
        //
        // Approche 3 — Fichier lock temporaire :
        //   Vérifier l'existence de /tmp/alert_lock_{event_id}
        //
        // Votre implémentation :
        // ...


        // ════════════════════════════════════════════════════════════════
        // TODO 2.2.B — Générer le rapport PDF en fichier temporaire
        // ════════════════════════════════════════════════════════════════
        //
        // $tempPdf  = sys_get_temp_dir() . '/report_event_' . $event['id'] . '.pdf';
        // generateReportPDF($pdo, $event['id'], 'F', $tempPdf);


        // ════════════════════════════════════════════════════════════════
        // TODO 2.2.C — Charger le template et envoyer l'email
        // ════════════════════════════════════════════════════════════════
        //
        // Template : mail/templates/alert.html
        // Placeholders : {{ORGANIZER_NAME}}, {{EVENT_TITLE}},
        //                {{FILL_PCT}}, {{REGISTERED}}, {{CAPACITY}},
        //                {{DASHBOARD_LINK}}
        //
        // try {
        //     $mail = createMailer();
        //     $mail->addAddress($event['organizer_email']);
        //     $mail->Subject = '⚠️ Alerte capacité — ' . $event['title'];
        //     $mail->Body    = $html;
        //     $mail->AltBody = strip_tags($html);
        //     $mail->addAttachment($tempPdf, 'rapport_' . $event['id'] . '.pdf');
        //     $mail->send();
        //
        //     // Marquer l'alerte comme envoyée (selon votre approche 2.2.A)
        //     // ...
        //
        //     // Nettoyer le fichier temporaire
        //     @unlink($tempPdf);
        //
        //     return true;
        //
        // } catch (\PHPMailer\PHPMailer\Exception $e) {
        //     logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage());
        //     return false;
        // }

        if (!empty($event['alert_sent'])) {
            return false;
        }

        $eventId = (int)$event['id'];
        $registered = isset($event['registered_count']) ? (int)$event['registered_count'] : 0;
        if ($registered === 0) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM registrations WHERE event_id = :event_id');
            $stmt->execute([':event_id' => $eventId]);
            $registered = (int)$stmt->fetchColumn();
        }

        $capacity = max(1, (int)$event['capacity']);
        $fillPct = (int)round(($registered / $capacity) * 100);
        $available = max(0, $capacity - $registered);

        $tempPdf = sys_get_temp_dir() . '/report_event_' . $eventId . '_' . time() . '.pdf';
        generateReportPDF($pdo, $eventId, 'F', $tempPdf);

        $templatePath = __DIR__ . '/templates/alert.html';
        $html = file_exists($templatePath)
            ? file_get_contents($templatePath)
            : '<h2>Alerte capacite</h2><p>{{EVENT_TITLE}} est a {{FILL_PCT}}%.</p>';

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/eventhub_mvp/events/register.php'), '/\\');
        $appBase = preg_replace('#/events$#', '', $basePath);
        $dashboardLink = $scheme . '://' . $host . $appBase . '/index.html';

        $html = str_replace(
            ['{{ORGANIZER_NAME}}', '{{EVENT_TITLE}}', '{{FILL_PCT}}', '{{REGISTERED}}', '{{CAPACITY}}', '{{AVAILABLE}}', '{{DASHBOARD_LINK}}', '{{YEAR}}'],
            ['Organisateur', htmlspecialchars($event['title']), $fillPct, $registered, $capacity, $available, $dashboardLink, date('Y')],
            $html
        );

        try {
            $mail = createMailer();
            $recipientEmail = defined('MAIL_RECEIVER') && MAIL_RECEIVER !== '' ? MAIL_RECEIVER : $event['organizer_email'];
            $mail->addAddress($recipientEmail, 'Organisateur');
            $mail->Subject = 'Alerte capacite - ' . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);
            if (file_exists($tempPdf)) {
                $mail->addAttachment($tempPdf, 'rapport_' . $eventId . '.pdf');
            }
            $mail->send();

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE events SET alert_sent = 1 WHERE id = :id AND alert_sent = 0');
            $stmt->execute([':id' => $eventId]);

            $log = $pdo->prepare(
                'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
                 VALUES (:type, :recipient, :event_id, NULL, NOW())'
            );
            $log->execute([
                ':type' => 'capacity_alert',
                ':recipient' => $recipientEmail,
                ':event_id' => $eventId,
            ]);
            $pdo->commit();

            @unlink($tempPdf);
            return true;
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            @unlink($tempPdf);
            self::$lastError = $e->getMessage();
            logMailError($pdo, 'capacity_alert', $recipientEmail ?? $event['organizer_email'], $e->getMessage());
            return false;
        }
    }
}
