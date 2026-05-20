<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/report.php                              ║
 * ║  Rapport de gestion multi-pages pour l'organisateur         ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : 🔴 À créer — Partie 3.2
 *
 * USAGE :
 *   GET  /pdf/report.php?event_id=3&token=xxx   → téléchargement
 *   $path = generateReportPDF($pdo, $eventId)   → chemin fichier (pour email)
 *
 * CONTENU ATTENDU (3 pages minimum) :
 *
 * ── PAGE 1 : Résumé exécutif ──────────────────────────────────────────
 *   Nom de l'événement, date, lieu, organisateur
 *   Capacité totale / Inscrits / Places disponibles
 *   Taux de remplissage (%)
 *   Date de génération du rapport
 *
 * ── PAGE 2 : Liste des inscrits ───────────────────────────────────────
 *   Tableau : N° | Nom | Email | Date inscription
 *   Trié par nom alphabétique
 *   Paginé si > 25 inscrits par page
 *
 * ── PAGE 3 : Statistiques visuelles ──────────────────────────────────
 *   🎯 DÉFI TECHNIQUE : Graphique en barres des inscriptions par jour
 *      → Généré en PHP pur avec les primitives TCPDF ou Dompdf
 *      → Sans JavaScript, sans image externe
 *      → Axes X (jours) et Y (nombre d'inscrits) annotés
 *      → Minimum 7 derniers jours
 *
 *   Avec TCPDF : utilisez Rect(), Line(), Cell(), SetFillColor()
 *   Avec Dompdf : construire le graphique en HTML/CSS inline
 *
 * EXIGENCES COMMUNES :
 *   ✅  Numérotation des pages (Page X / Y)
 *   ✅  En-tête répété sur chaque page (titre + logo)
 *   ✅  Pied de page avec date de génération
 */

require_once __DIR__ . '/../config/db.php';

// TODO : Chargez la même bibliothèque que dans ticket.php (cohérence)
require_once __DIR__ . '/../../lib/tcpdf/tcpdf.php';


// ═════════════════════════════════════════════════════════════════════════
// FONCTION PRINCIPALE — À implémenter
// ═════════════════════════════════════════════════════════════════════════

/**
 * Génère le rapport PDF complet pour un événement.
 *
 * @param  PDO    $pdo
 * @param  int    $eventId
 * @param  string $output    'D' = download  |  'F' = save file  |  'S' = string
 * @param  string $filePath  Chemin si output = 'F'
 * @return string|void
 */
function generateReportPDF(PDO $pdo, int $eventId, string $output = 'D', string $filePath = '')
{
    // ── Récupérer l'événement (fourni) ────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT e.*,
                COUNT(r.id)                            AS registered_count,
                (e.capacity - COUNT(r.id))             AS available_places,
                ROUND(COUNT(r.id)/e.capacity * 100)    AS fill_pct
         FROM   events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE  e.id = :id
         GROUP  BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        die('Événement introuvable.');
    }

    // ── Récupérer la liste des inscrits (fourni) ──────────────────────
    $stmt = $pdo->prepare(
        'SELECT id, name, email, registered_at
         FROM   registrations
         WHERE  event_id = :id
         ORDER  BY name ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $registrations = $stmt->fetchAll();

    // ── Récupérer les stats par jour — 7 derniers jours (fourni) ─────
    $stmt = $pdo->prepare(
        'SELECT DATE(registered_at) AS day,
                COUNT(*)            AS count
         FROM   registrations
         WHERE  event_id    = :id
           AND  registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP  BY DATE(registered_at)
         ORDER  BY day ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $statsByDay = $stmt->fetchAll();

    // ════════════════════════════════════════════════════════════════════
    // TODO 3.2 — PAGE 1 : Résumé exécutif
    // ════════════════════════════════════════════════════════════════════
    // Créez la première page avec les informations de l'événement
    // Utilisez les variables $event['title'], $event['fill_pct'], etc.


    // ════════════════════════════════════════════════════════════════════
    // TODO 3.2 — PAGE 2 : Liste des inscrits
    // ════════════════════════════════════════════════════════════════════
    // Tableau trié avec pagination automatique si > 25 inscrits
    // Utilisez le tableau $registrations


    // ════════════════════════════════════════════════════════════════════
    // TODO 3.2 — PAGE 3 : Graphique en barres (DÉFI TECHNIQUE)
    // ════════════════════════════════════════════════════════════════════
    //
    // Données disponibles dans $statsByDay :
    //   [['day' => '2025-09-15', 'count' => 5], ...]
    //
    // Si $statsByDay est vide, affichez un message "Aucune inscription récente"
    //
    // Pour TCPDF, exemple de logique graphique :
    //
    //   $maxCount   = max(array_column($statsByDay, 'count'));
    //   $barWidth   = 20;   // mm
    //   $chartH     = 80;   // hauteur totale du graphique mm
    //   $originX    = 30;   // marge gauche
    //   $originY    = 200;  // position Y du bas du graphique
    //
    //   foreach ($statsByDay as $i => $row) {
    //       $barH = ($row['count'] / $maxCount) * $chartH;
    //       $x    = $originX + $i * ($barWidth + 5);
    //       $y    = $originY - $barH;
    //
    //       $pdf->SetFillColor(37, 99, 235);      // bleu
    //       $pdf->Rect($x, $y, $barWidth, $barH, 'F');
    //
    //       // Label valeur au-dessus de la barre
    //       $pdf->SetXY($x, $y - 6);
    //       $pdf->Cell($barWidth, 5, $row['count'], 0, 0, 'C');
    //
    //       // Label jour en dessous
    //       $pdf->SetXY($x, $originY + 2);
    //       $pdf->Cell($barWidth, 5, date('d/m', strtotime($row['day'])), 0, 0, 'C');
    //   }
    //
    // N'oubliez pas les axes (lignes horizontale et verticale)

    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Rapport - ' . $event['title']);
    $pdf->SetMargins(14, 18, 14);
    $pdf->SetAutoPageBreak(true, 16);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);

    $registered = (int)$event['registered_count'];
    $capacity = (int)$event['capacity'];
    $available = max(0, (int)$event['available_places']);
    $fillPct = (int)$event['fill_pct'];

    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 20);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 12, 'Rapport evenement', 0, 1, 'C');
    $pdf->Ln(4);
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->Cell(0, 8, $event['title'], 0, 1);
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(0, 6, 'Date: ' . date('d/m/Y H:i', strtotime($event['event_date'])), 0, 1);
    $pdf->Cell(0, 6, 'Lieu: ' . $event['location'], 0, 1);
    $pdf->Cell(0, 6, 'Organisateur: ' . $event['organizer_email'], 0, 1);
    $pdf->Ln(6);

    $summary = '
        <table border="1" cellpadding="8">
            <tr style="background-color:#f1f5f9;font-weight:bold;">
                <td>Indicateur</td><td>Valeur</td>
            </tr>
            <tr><td>Capacite totale</td><td>' . $capacity . '</td></tr>
            <tr><td>Inscrits</td><td>' . $registered . '</td></tr>
            <tr><td>Places disponibles</td><td>' . $available . '</td></tr>
            <tr><td>Taux de remplissage</td><td>' . $fillPct . '%</td></tr>
            <tr><td>Genere le</td><td>' . date('d/m/Y H:i') . '</td></tr>
        </table>';
    $pdf->writeHTML($summary, true, false, true, false, '');

    $pdf->AddPage();
    $pdf->SetTextColor(15, 31, 61);
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'Liste des inscrits', 0, 1);
    $pdf->SetFont('helvetica', '', 9);

    $rows = '';
    foreach ($registrations as $index => $registration) {
        $rows .= '<tr>
            <td style="width:10%;text-align:center;">' . ($index + 1) . '</td>
            <td style="width:35%;">' . htmlspecialchars($registration['name']) . '</td>
            <td style="width:35%;">' . htmlspecialchars($registration['email']) . '</td>
            <td style="width:20%;text-align:center;">' . date('d/m/Y H:i', strtotime($registration['registered_at'])) . '</td>
        </tr>';
    }
    if ($rows === '') {
        $rows = '<tr><td colspan="4">Aucun inscrit.</td></tr>';
    }

    $table = '<table border="1" cellpadding="5">
        <tr style="background-color:#e2e8f0;font-weight:bold;">
            <td style="width:10%;text-align:center;">No</td>
            <td style="width:35%;">Nom</td>
            <td style="width:35%;">Email</td>
            <td style="width:20%;text-align:center;">Inscription</td>
        </tr>' . $rows . '</table>';
    $pdf->writeHTML($table, true, false, true, false, '');

    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'Inscriptions recentes', 0, 1);

    if (empty($statsByDay)) {
        $pdf->SetFont('helvetica', '', 11);
        $pdf->Cell(0, 10, 'Aucune inscription recente.', 0, 1, 'C');
    } else {
        $originX = 28;
        $originY = 180;
        $chartH = 80;
        $barW = 18;
        $gap = 6;
        $maxCount = max(array_map('intval', array_column($statsByDay, 'count'))) ?: 1;

        $pdf->SetDrawColor(71, 85, 105);
        $pdf->Line($originX, $originY, $originX, $originY - $chartH);
        $pdf->Line($originX, $originY, 185, $originY);
        $pdf->SetFillColor(37, 99, 235);
        $pdf->SetFont('helvetica', '', 8);

        foreach ($statsByDay as $i => $row) {
            $count = (int)$row['count'];
            $barH = ($count / $maxCount) * $chartH;
            $x = $originX + 10 + ($i * ($barW + $gap));
            $y = $originY - $barH;
            $pdf->Rect($x, $y, $barW, $barH, 'F');
            $pdf->SetXY($x, $y - 6);
            $pdf->Cell($barW, 5, (string)$count, 0, 0, 'C');
            $pdf->SetXY($x, $originY + 2);
            $pdf->Cell($barW, 5, date('d/m', strtotime($row['day'])), 0, 0, 'C');
        }
    }

    if ($output === 'F') {
        if ($filePath === '') {
            $filePath = sys_get_temp_dir() . '/report_event_' . $eventId . '.pdf';
        }
        $pdf->Output($filePath, 'F');
        return $filePath;
    }

    if ($output === 'S') {
        return $pdf->Output('', 'S');
    }

    $pdf->Output('rapport_event_' . $eventId . '.pdf', 'D');
    exit;
}


// ── Point d'entrée GET ────────────────────────────────────────────────────
if (php_sapi_name() !== 'cli' && isset($_GET['event_id'])) {
    // TODO : Vérifier que l'utilisateur est bien l'organisateur de cet événement
    $pdo = getDB();
    generateReportPDF($pdo, (int)$_GET['event_id'], 'D');
}
