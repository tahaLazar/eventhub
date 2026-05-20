<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/ticket.php                              ║
 * ║  Génération du ticket PDF d'inscription                     ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : 🔴 À créer — Partie 3.1
 *
 * USAGE — Deux modes :
 *
 *   Mode téléchargement (depuis le navigateur) :
 *     GET /pdf/ticket.php?registration_id=42&token=abc123
 *
 *   Mode génération pour email (appelé depuis events/register.php) :
 *     $path = generateTicketPDF($pdo, $registrationId, $token);
 *     → retourne le chemin du fichier temporaire
 *
 * CONTENU ATTENDU DU TICKET :
 *   ✅  Logo EventHub Pro (assets/img/logo.png)
 *   ✅  Nom et email du participant
 *   ✅  Titre, date, lieu de l'événement
 *   ✅  Numéro d'inscription unique
 *   ✅  QR Code encodant : eventId|registrationId|token
 *   ✅  Couleur dynamique selon la catégorie de l'événement
 *   ✅  Lien de désinscription
 *   ✅  [DÉFI CRÉATIF] Élément visuel distinctif de votre choix
 *
 * BIBLIOTHÈQUE :
 *   Justifiez votre choix (TCPDF ou Dompdf) en commentaire ci-dessous.
 *
 *   Mon choix : ________________________
 *   Justification : ____________________
 */

require_once __DIR__ . '/../config/db.php';

error_reporting(E_ALL & ~E_DEPRECATED);

// ── Chargement de la bibliothèque PDF ─────────────────────────────────────
// TODO : Décommentez la ligne correspondant à votre choix

// Option A — TCPDF
require_once __DIR__ . '/../../lib/tcpdf/tcpdf.php';

// Option B — Dompdf
// require_once __DIR__ . '/../vendor/autoload.php';
// use Dompdf\Dompdf;
// use Dompdf\Options;

// ── Chargement bibliothèque QR Code ───────────────────────────────────────
require_once __DIR__ . '/../../lib/phpqrcode/qrlib.php';
// (génère un QR Code PNG temporaire à inclure dans le PDF)

// ═════════════════════════════════════════════════════════════════════════
// FONCTION PRINCIPALE — À implémenter
// ═════════════════════════════════════════════════════════════════════════

/**
 * Génère le ticket PDF pour une inscription donnée.
 *
 * @param  PDO    $pdo
 * @param  int    $registrationId
 * @param  string $token           Token de désinscription
 * @param  string $output          'D' = download, 'F' = save to file, 'S' = string
 * @param  string $filePath        Chemin de sauvegarde si output = 'F'
 * @return string|void             Chemin du fichier si output='F', sinon envoi direct
 */
function generateTicketPDF(
    PDO    $pdo,
    int    $registrationId,
    string $token,
    string $output   = 'D',
    string $filePath = ''
) {
    // ── Récupérer les données de l'inscription (fourni) ───────────────
    $stmt = $pdo->prepare(
        'SELECT r.id,
                r.name,
                r.email,
                r.registered_at,
                e.id AS event_id,
                e.title,
                e.event_date,
                e.location,
                e.category,
                e.capacity,
                COUNT(reg2.id) AS registered_count
         FROM   registrations r
         JOIN   events e         ON e.id = r.event_id
         LEFT JOIN registrations reg2 ON reg2.event_id = e.id
         WHERE  r.id    = :rid
           AND  r.token = :token
         GROUP BY r.id'
    );
    $stmt->execute([':rid' => $registrationId, ':token' => $token]);
    $data = $stmt->fetch();

    if (!$data) {
        http_response_code(404);
        die('Inscription introuvable ou token invalide.');
    }

    // ── Couleurs par catégorie ─────────────────────────────────────────
    $categoryColors = [
        'tech'     => ['primary' => '#2563EB', 'light' => '#DBEAFE'],
        'design'   => ['primary' => '#7C3AED', 'light' => '#EDE9FE'],
        'business' => ['primary' => '#EA580C', 'light' => '#FEF3C7'],
        'science'  => ['primary' => '#16A34A', 'light' => '#DCFCE7'],
    ];
    $colors = $categoryColors[$data['category']] ?? ['primary' => '#0F1F3D', 'light' => '#F8FAFC'];

    // ── Données du QR Code ─────────────────────────────────────────────
    $qrData = $data['event_id'] . '|' . $registrationId . '|' . $token;
    $qrTempFile = sys_get_temp_dir() . '/eventhub_qr_' . $registrationId . '_' . time() . '.png';
    QRcode::png($qrData, $qrTempFile, QR_ECLEVEL_M, 4, 1);

    // ════════════════════════════════════════════════════════════════════
    // TODO 3.1 — Construire le PDF
    // ════════════════════════════════════════════════════════════════════
    //
    // Structure attendue du ticket (A5 paysage conseillé) :
    //
    // ┌─────────────────────────────────────────────┐
    // │  [BANDEAU couleur catégorie]                 │
    // │  Logo EventHub Pro          TICKET N° 00042  │
    // ├────────────────────────┬────────────────────┤
    // │  Titre de l'événement  │                    │
    // │  📅 Date               │   [QR CODE]        │
    // │  📍 Lieu               │                    │
    // ├────────────────────────┴────────────────────┤
    // │  Participant : Yassine El Fassi              │
    // │  Email       : yassine@example.ma            │
    // │  Inscrit le  : 15/09/2025 à 10:32            │
    // ├──────────────────────────────────────────────┤
    // │  [DÉFI CRÉATIF] Élément visuel de votre choix│
    // ├──────────────────────────────────────────────┤
    // │  Désinscription : https://.../?token=abc123  │
    // └──────────────────────────────────────────────┘

    // TCPDF — exemple de démarrage :
    // $pdf = new TCPDF('L', 'mm', 'A5', true, 'UTF-8');
    // $pdf->SetCreator('EventHub Pro');
    // $pdf->SetAuthor('ENSA Marrakech');
    // $pdf->SetTitle('Ticket — ' . $data['title']);
    // $pdf->SetMargins(10, 10, 10);
    // $pdf->AddPage();
    // ... votre code de mise en page ...

    // Dompdf — exemple de démarrage :
    // $options = new Options();
    // $options->set('isRemoteEnabled', true);
    // $dompdf = new Dompdf($options);
    // $html = renderTicketHTML($data, $colors, $qrTempFile);
    // $dompdf->loadHtml($html);
    // $dompdf->setPaper('A5', 'landscape');
    // $dompdf->render();
    // ... output ...

    $pdf = new TCPDF('L', 'mm', 'A5', true, 'UTF-8', false);
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Ticket - ' . $data['title']);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(10, 10, 10);
    $pdf->AddPage();

    [$r, $g, $b] = sscanf($colors['primary'], "#%02x%02x%02x");
    $pdf->SetFillColor($r, $g, $b);
    $pdf->Rect(0, 0, 210, 16, 'F');

    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetXY(10, 4);
    $pdf->Cell(190, 8, 'EventHub Pro - Ticket officiel', 0, 0, 'C');

    $logoPath = __DIR__ . '/../assets/img/logo.png';
    if (file_exists($logoPath)) {
        $pdf->Image($logoPath, 12, 22, 34);
    }

    $pdf->SetTextColor(15, 31, 61);
    $pdf->SetFont('helvetica', 'B', 15);
    $pdf->SetXY(12, 31);
    $pdf->MultiCell(122, 8, $data['title'], 0, 'L');

    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->SetXY(12, 50);
    $pdf->Cell(120, 6, 'Date: ' . date('d/m/Y H:i', strtotime($data['event_date'])), 0, 1);
    $pdf->SetX(12);
    $pdf->Cell(120, 6, 'Lieu: ' . $data['location'], 0, 1);

    $pdf->SetDrawColor(226, 232, 240);
    $pdf->Line(12, 68, 198, 68);

    $pdf->SetTextColor(15, 31, 61);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->SetXY(12, 76);
    $pdf->Cell(120, 6, 'Participant', 0, 1);
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetX(12);
    $pdf->Cell(120, 6, 'Nom: ' . $data['name'], 0, 1);
    $pdf->SetX(12);
    $pdf->Cell(120, 6, 'Email: ' . $data['email'], 0, 1);
    $pdf->SetX(12);
    $pdf->Cell(120, 6, 'Inscrit le: ' . date('d/m/Y H:i', strtotime($data['registered_at'])), 0, 1);
    $pdf->SetX(12);
    $pdf->Cell(120, 6, 'Ticket No: ' . str_pad((string)$registrationId, 5, '0', STR_PAD_LEFT), 0, 1);

    $pdf->Image($qrTempFile, 148, 38, 42, 42, 'PNG');
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetXY(143, 82);
    $pdf->MultiCell(52, 5, 'QR code de validation', 0, 'C');

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/eventhub_mvp/pdf/ticket.php';
    $unsubscribe = $scheme . '://' . $host . dirname($scriptName) . '/../unsubscribe.php?token=' . urlencode($token);

    $pdf->SetFillColor(248, 250, 252);
    $pdf->RoundedRect(12, 114, 186, 12, 2, '1111', 'F');
    $pdf->SetXY(15, 116);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(180, 5, 'Desinscription: ' . $unsubscribe, 0, 1, 'L');

    @unlink($qrTempFile);

    if ($output === 'F') {
        if ($filePath === '') {
            $filePath = sys_get_temp_dir() . '/ticket_' . $registrationId . '.pdf';
        }
        $pdf->Output($filePath, 'F');
        return $filePath;
    }

    if ($output === 'S') {
        return $pdf->Output('', 'S');
    }

    $pdf->Output('ticket_' . $registrationId . '.pdf', 'D');
    exit;
}

// ── Point d'entrée GET (téléchargement direct) ────────────────────────────
if (php_sapi_name() !== 'cli' && isset($_GET['registration_id'], $_GET['token'])) {
    $pdo = getDB();
    generateTicketPDF(
        $pdo,
        (int)$_GET['registration_id'],
        htmlspecialchars($_GET['token']),
        'D'
    );
}
