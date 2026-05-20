<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — app/Controllers/PdfController.php            ║
 * ║  Contrôleur de génération de PDF (TCPDF & QR Code)           ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

namespace App\Controllers;

// Désactive l'affichage des avertissements obsolètes de phpqrcode sous PHP 8.4+
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');

// Inclusion manuelle des bibliothèques (Option B de la structure lib/)
require_once __DIR__ . '/../../lib/tcpdf/tcpdf.php';
require_once __DIR__ . '/../../lib/phpqrcode/qrlib.php';

use TCPDF;
use Core\Database;

class PdfController
{
    private static $categoryColors = [
        'tech'     => ['primary' => [37, 99, 235],  'light' => [219, 234, 254], 'hex' => '#2563EB'],
        'design'   => ['primary' => [124, 58, 237], 'light' => [237, 233, 254], 'hex' => '#7C3AED'],
        'business' => ['primary' => [234, 88, 12],  'light' => [254, 243, 199], 'hex' => '#EA580C'],
        'science'  => ['primary' => [22, 163, 74],  'light' => [220, 252, 231], 'hex' => '#16A34A'],
    ];

    /**
     * Génère le billet d'inscription au format PDF.
     *
     * @param array  $registration Données d'inscription (id, name, email, token)
     * @param array  $event        Données de l'événement (title, event_date, location, category)
     * @param string $outputMode   Mode TCPDF ('I' pour affichage, 'F' pour fichier local, 'S' pour chaîne de texte)
     * @param string $savePath     Chemin de sauvegarde si $outputMode === 'F'
     * @return string|bool         Le PDF sous forme de chaîne de caractères ou true/false selon le mode
     */
    public static function generateTicket(array $registration, array $event, string $outputMode = 'I', string $savePath = '')
    {
        // Récupère les couleurs associées à la catégorie
        $cat = $event['category'] ?? 'tech';
        $colors = self::$categoryColors[$cat] ?? self::$categoryColors['tech'];

        // Instanciation de TCPDF
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('EventHub Pro');
        $pdf->SetAuthor('ENSA Marrakech');
        $pdf->SetTitle('Votre Billet — ' . $event['title']);

        // Supprime les en-têtes et pieds de page par défaut de TCPDF
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 15);

        // Ajoute la page
        $pdf->AddPage();

        // 1. Bandeau de Catégorie (Bordure supérieure)
        $pdf->SetFillColor($colors['primary'][0], $colors['primary'][1], $colors['primary'][2]);
        $pdf->Rect(0, 0, 210, 15, 'F');

        // Logo EventHub Pro (Partie 3.1 : En-tête avec logo)
        $logoPath = __DIR__ . '/../../public/assets/img/logo.png';
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 15, 23, 40, 0, 'PNG');
        } else {
            // Placeholder textuel si le logo est absent
            $pdf->SetFont('Helvetica', 'B', 18);
            $pdf->SetTextColor(30, 41, 59);
            $pdf->Text(15, 22, 'EventHub Pro');
        }

        // Titre du billet à droite de l'en-tête
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetTextColor($colors['primary'][0], $colors['primary'][1], $colors['primary'][2]);
        $pdf->Cell(0, 20, 'BILLET D\'ENTRÉE OFFICIEL', 0, 1, 'R');
        $pdf->Ln(8);

        // Dessine une ligne de séparation
        $pdf->SetLineStyle(['width' => 0.5, 'color' => [226, 232, 240]]);
        $pdf->Line(15, 42, 195, 42);
        $pdf->Ln(5);

        // 2. Corps du Ticket (Grid 2 colonnes simulée en TCPDF)
        $pdf->SetTextColor(30, 41, 59);
        
        // Colonne de gauche : Infos événement et participant
        $xLeft = 15;
        $yStart = $pdf->GetY();

        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetXY($xLeft, $yStart);
        $pdf->Cell(110, 8, $event['title'], 0, 1, 'L');
        
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(110, 6, '📅 ' . self::formatDateFrench($event['event_date']), 0, 1, 'L');
        $pdf->Cell(110, 6, '📍 ' . $event['location'], 0, 1, 'L');
        $pdf->Ln(5);

        $pdf->SetTextColor(30, 41, 59);
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->Cell(110, 6, 'INFORMATIONS PARTICIPANT', 0, 1, 'L');
        
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Cell(110, 5, 'Nom : ' . $registration['name'], 0, 1, 'L');
        $pdf->Cell(110, 5, 'Email : ' . $registration['email'], 0, 1, 'L');
        $pdf->Cell(110, 5, 'Date d\'inscription : ' . date('d/m/Y H:i', strtotime($registration['registered_at'])), 0, 1, 'L');
        $pdf->Cell(110, 5, 'Billet N° : ' . $registration['id'] . '-' . substr($registration['token'], 0, 8), 0, 1, 'L');

        // Colonne de droite : QR Code (Partie 3.1 : Unique QR Code)
        // Code QR encodant eventId|registrationId|token
        $qrText = $event['id'] . '|' . $registration['id'] . '|' . $registration['token'];
        
        // Génération du QR Code sous forme de fichier temporaire
        $tempDir = __DIR__ . '/../../public/scratch';
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0777, true);
        }
        $tempQrFile = $tempDir . '/qr_' . $registration['token'] . '.png';
        
        // Appelle la bibliothèque phpqrcode pour dessiner le code
        \QRcode::png($qrText, $tempQrFile, QR_ECLEVEL_L, 4, 1);

        // Injecte l'image du QR Code
        $xRight = 135;
        $pdf->Image($tempQrFile, $xRight, $yStart, 50, 50, 'PNG');
        
        // Nettoyage du fichier temporaire du QR Code après inclusion
        if (file_exists($tempQrFile)) {
            register_shutdown_function(function() use ($tempQrFile) {
                @unlink($tempQrFile);
            });
        }

        // 3. Cadre esthétique et instructions de désinscription
        $pdf->SetY($yStart + 60);
        $pdf->SetFillColor($colors['light'][0], $colors['light'][1], $colors['light'][2]);
        $pdf->SetTextColor($colors['primary'][0], $colors['primary'][1], $colors['primary'][2]);
        
        $infoText = "Veuillez présenter ce billet imprimé ou sur votre smartphone à l'entrée de l'événement.\nEn cas d'empêchement, vous pouvez annuler votre inscription à tout moment.";
        $pdf->MultiCell(0, 15, $infoText, 1, 'C', true, 1, '', '', true, 0, false, true, 0, 'M');

        // Nettoyer la mémoire tampon avant sortie pour éviter les erreurs d'en-tête
        if (ob_get_length()) {
            ob_clean();
        }

        if ($outputMode === 'F') {
            $pdf->Output($savePath, 'F');
            return true;
        } elseif ($outputMode === 'S') {
            return $pdf->Output('', 'S');
        } else {
            $pdf->Output('ticket_' . $event['id'] . '.pdf', 'I');
            exit;
        }
    }

    /**
     * Génère un rapport PDF multi-pages sur l'événement (Partie 3.2).
     *
     * @param array  $event          Données de l'événement
     * @param array  $registrations  Liste des inscrits
     * @param string $outputMode     Mode de sortie
     * @param string $savePath       Chemin local
     * @return string|bool
     */
    public static function generateReport(array $event, array $registrations, string $outputMode = 'I', string $savePath = '')
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('EventHub Pro');
        $pdf->SetAuthor('Organisateur');
        $pdf->SetTitle('Rapport d\'événement — ' . $event['title']);

        // En-tête et pied de page
        $pdf->setHeaderFont(['Helvetica', 'B', 8]);
        $pdf->setFooterFont(['Helvetica', '', 8]);
        $pdf->SetHeaderData('', 0, 'EventHub Pro — Rapport d\'événement', 'Généré le ' . date('d/m/Y H:i'));
        
        $pdf->SetMargins(15, 20, 15);
        $pdf->SetHeaderMargin(5);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 15);

        // ════════════════════════════════════════════════════════════════════
        // PAGE 1 : Synthèse managériale (Executive Summary)
        // ════════════════════════════════════════════════════════════════════
        $pdf->AddPage();
        
        $pdf->SetTextColor(30, 41, 59);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->Cell(0, 10, 'SYNTHÈSE MANAGÉRIALE', 0, 1, 'C');
        $pdf->Ln(5);

        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->Cell(0, 8, $event['title'], 0, 1, 'L');
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 6, '📅 Organisé le : ' . self::formatDateFrench($event['event_date']), 0, 1, 'L');
        $pdf->Cell(0, 6, '📍 Lieu : ' . $event['location'], 0, 1, 'L');
        $pdf->Cell(0, 6, '✉️ Contact : ' . $event['organizer_email'], 0, 1, 'L');
        $pdf->Ln(5);

        $pdf->SetTextColor(30, 41, 59);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->MultiCell(0, 15, "Description de l'événement :\n" . $event['description'], 0, 'L');
        $pdf->Ln(10);

        // Tableau des chiffres clés
        $registered = count($registrations);
        $capacity = (int)$event['capacity'];
        $fillPct = round(($registered / $capacity) * 100);
        $placesLeft = max(0, $capacity - $registered);

        $htmlStats = "
        <table border='1' cellpadding='8' style='border-color:#cbd5e1; width:100%; border-collapse:collapse; font-family:sans-serif;'>
            <tr bgcolor='#f1f5f9'>
                <th style='font-weight:bold; width:50%;'>Indicateur</th>
                <th style='font-weight:bold; width:50%; text-align:center;'>Valeur</th>
            </tr>
            <tr>
                <td>Capacité Totale</td>
                <td style='text-align:center;'>{$capacity} places</td>
            </tr>
            <tr>
                <td>Nombre d'inscrits</td>
                <td style='text-align:center;'><strong>{$registered}</strong></td>
            </tr>
            <tr>
                <td>Places restantes</td>
                <td style='text-align:center;'>{$placesLeft} places</td>
            </tr>
            <tr>
                <td>Taux de remplissage</td>
                <td style='text-align:center; font-weight:bold; color:" . ($fillPct >= 80 ? '#b91c1c' : '#2563eb') . ";'>{$fillPct}%</td>
            </tr>
            <tr>
                <td>Estimation revenus (Simulation à 150 DH / place)</td>
                <td style='text-align:center; font-weight:bold; color:#16a34a;'>" . ($registered * 150) . " DH</td>
            </tr>
        </table>";
        
        $pdf->writeHTML($htmlStats);

        // ════════════════════════════════════════════════════════════════════
        // PAGE 2 : Liste des participants (triée par ordre alphabétique)
        // ════════════════════════════════════════════════════════════════════
        $pdf->AddPage();
        
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'LISTE DES PARTICIPANTS', 0, 1, 'L');
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Cell(0, 6, "Total de participants inscrits : {$registered}", 0, 1, 'L');
        $pdf->Ln(5);

        if (empty($registrations)) {
            $pdf->Cell(0, 10, 'Aucun participant inscrit pour le moment.', 0, 1, 'C');
        } else {
            $htmlTable = "
            <table border='1' cellpadding='6' style='border-color:#cbd5e1; width:100%; border-collapse:collapse; font-size:11px;'>
                <tr bgcolor='#e2e8f0' style='font-weight:bold; text-align:center;'>
                    <th style='width:10%;'>N°</th>
                    <th style='width:40%;'>Nom Complet</th>
                    <th style='width:30%;'>Adresse Email</th>
                    <th style='width:20%;'>Date d'Inscription</th>
                </tr>";

            $i = 1;
            foreach ($registrations as $r) {
                $regDate = date('d/m/Y H:i', strtotime($r['registered_at']));
                $name = htmlspecialchars($r['name']);
                $email = htmlspecialchars($r['email']);
                
                $bgColor = ($i % 2 === 0) ? '#f8fafc' : '#ffffff';
                $htmlTable .= "
                <tr bgcolor='{$bgColor}'>
                    <td style='text-align:center;'>{$i}</td>
                    <td> {$name}</td>
                    <td> {$email}</td>
                    <td style='text-align:center;'>{$regDate}</td>
                </tr>";
                $i++;
            }
            $htmlTable .= "</table>";
            $pdf->writeHTML($htmlTable);
        }

        // ════════════════════════════════════════════════════════════════════
        // PAGE 3 : Graphique des inscriptions par jour (Primitifs TCPDF)
        // ════════════════════════════════════════════════════════════════════
        $pdf->AddPage();
        
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'CHRONOLOGIE DES INSCRIPTIONS', 0, 1, 'L');
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Cell(0, 6, "Nombre de réservations enregistrées par date", 0, 1, 'L');
        $pdf->Ln(10);

        // Groupement des inscriptions par jour
        $timeline = [];
        foreach ($registrations as $r) {
            $day = date('d/m', strtotime($r['registered_at']));
            if (!isset($timeline[$day])) {
                $timeline[$day] = 0;
            }
            $timeline[$day]++;
        }

        // Tri chronologique des jours
        uksort($timeline, function($a, $b) {
            return strtotime(str_replace('/', '-', $a)) <=> strtotime(str_replace('/', '-', $b));
        });

        // Paramètres du repère graphique
        $x_origin     = 35;
        $y_origin     = 180;
        $chart_width  = 145;
        $chart_height = 80;

        // Tracé des axes
        $pdf->SetLineStyle(['width' => 0.5, 'color' => [71, 85, 105]]); // Gris ardoise
        // Axe des ordonnées (Y)
        $pdf->Line($x_origin, $y_origin, $x_origin, $y_origin - $chart_height);
        // Axe des abscisses (X)
        $pdf->Line($x_origin, $y_origin, $x_origin + $chart_width, $y_origin);

        // Échelle verticale
        $max_val = !empty($timeline) ? max($timeline) : 1;
        $y_scale = $chart_height / ($max_val * 1.2); // 20% de marge haute

        // Tracé de la grille et des graduations sur l'axe Y
        $grid_steps = 4;
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(100, 116, 139);
        for ($k = 0; $k <= $grid_steps; $k++) {
            $val = round(($max_val / $grid_steps) * $k, 1);
            $y_pos = $y_origin - ($val * $y_scale);
            
            // Grille horizontale
            $pdf->SetLineStyle(['width' => 0.1, 'color' => [226, 232, 240]]);
            $pdf->Line($x_origin, $y_pos, $x_origin + $chart_width, $y_pos);
            
            // Valeurs sur l'axe
            $pdf->Text($x_origin - 10, $y_pos - 3, $val);
        }

        // Tracé des barres (rectangles pleins)
        $num_bars = count($timeline);
        if ($num_bars > 0) {
            $bar_width = min(15, ($chart_width - 20) / $num_bars);
            $gap       = min(10, $bar_width * 0.5);
            $x_pos     = $x_origin + 10;

            // Couleur des barres
            $pdf->SetFillColor(37, 99, 235); // Bleu primaire
            $pdf->SetLineStyle(['width' => 0.1, 'color' => [29, 78, 216]]);

            foreach ($timeline as $day => $count) {
                $bar_h = $count * $y_scale;
                
                // Dessine le rectangle représentant le jour
                $pdf->Rect($x_pos, $y_origin - $bar_h, $bar_width, $bar_h, 'DF');
                
                // Valeur au dessus de la barre
                $pdf->SetFont('Helvetica', 'B', 8);
                $pdf->SetTextColor(30, 41, 59);
                $pdf->Text($x_pos + ($bar_width/2) - 2, $y_origin - $bar_h - 4, $count);
                
                // Date sous l'axe
                $pdf->SetFont('Helvetica', '', 8);
                $pdf->SetTextColor(71, 85, 105);
                $pdf->Text($x_pos + ($bar_width/2) - 4, $y_origin + 4, $day);

                $x_pos += $bar_width + $gap;
                if ($x_pos > ($x_origin + $chart_width - 5)) {
                    break; // Sécurité de débordement
                }
            }
        } else {
            $pdf->SetXY($x_origin + 10, $y_origin - 40);
            $pdf->Cell(0, 10, 'Données insuffisantes pour tracer le graphique.', 0, 1, 'C');
        }

        if (ob_get_length()) {
            ob_clean();
        }

        if ($outputMode === 'F') {
            $pdf->Output($savePath, 'F');
            return true;
        } elseif ($outputMode === 'S') {
            return $pdf->Output('', 'S');
        } else {
            $pdf->Output('rapport_' . $event['id'] . '.pdf', 'I');
            exit;
        }
    }

    /**
     * Formate une date ISO en français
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
