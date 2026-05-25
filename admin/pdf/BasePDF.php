<?php
// admin/pdf/BasePDF.php
require_once dirname(__DIR__) . '/vendor/tcpdf/tcpdf.php';

class BasePDF extends TCPDF {
    private $company = 'LA GUARDIA FC';
    private $subtitle = 'Centro de Alto Rendimiento Deportivo';
    private $logoPath;
    private $primaryColor = [30, 60, 114];
    private $textColor = [30, 41, 59];
    private $mutedColor = [100, 116, 139];

    public function __construct() {
        parent::__construct(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        $this->logoPath = dirname(__DIR__) . '/../uploads/clubs/logo.jpg';
        $this->SetCreator($this->company);
        $this->SetAuthor($this->company);
        $this->SetMargins(15, 20, 15);
        $this->SetAutoPageBreak(TRUE, 25);
        $this->setFontSubsetting(true);
    }

    public function Header() {
        // Logo
        if (file_exists($this->logoPath)) {
            $this->Image($this->logoPath, 15, 10, 25, 25, 'JPG', '', 'T', false, 300, '', false, false, 0, false, false, false);
        }

        // Título Empresa
        $this->SetXY(45, 12);
        $this->SetFont('helvetica', 'B', 18);
        $this->SetTextColor(...$this->primaryColor);
        $this->Cell(0, 8, $this->company, 0, 1, 'L');

        $this->SetFont('helvetica', '', 10);
        $this->SetTextColor(...$this->mutedColor);
        $this->Cell(0, 6, $this->subtitle, 0, 1, 'L');

        // Línea decorativa
        $this->SetY(38);
        $this->SetFillColor(...$this->primaryColor);
        $this->Cell(0, 1.5, '', 0, 1, '', true);
        $this->Ln(8);
    }

    public function Footer() {
        $this->SetY(-20);
        $this->SetFont('helvetica', 'I', 8);
        $this->SetTextColor(...$this->mutedColor);
        
        $this->Cell(0, 5, 'Página ' . $this->getAliasNumPage() . ' de ' . $this->getAliasNbPages(), 0, 0, 'L');
        $this->Cell(0, 5, 'Generado: ' . date('d/m/Y H:i'), 0, 0, 'C');
        $this->Cell(0, 5, 'Documento confidencial - ' . $this->company, 0, 0, 'R');
        $this->Ln();
        
        // Línea final
        $this->SetFillColor(...$this->primaryColor);
        $this->Cell(0, 0.5, '', 0, 1, '', true);
    }

    // Método utilitario para tablas profesionales
    public function createTable($headers, $rows, $colWidths = null) {
        $this->SetFont('helvetica', 'B', 9);
        $this->SetFillColor(241, 245, 249);
        $this->SetTextColor(...$this->primaryColor);
        
        // Encabezado
        foreach ($headers as $i => $h) {
            $w = $colWidths[$i] ?? (170 / count($headers));
            $this->Cell($w, 7, mb_strtoupper($h), 1, 0, 'C', true);
        }
        $this->Ln();

        // Filas
        $this->SetFont('helvetica', '', 9);
        $this->SetTextColor(...$this->textColor);
        $fill = false;
        
        foreach ($rows as $row) {
            $this->SetFillColor($fill ? 255 : 248, $fill ? 255 : 250, $fill ? 255 : 252);
            foreach ($row as $i => $cell) {
                $w = $colWidths[$i] ?? (170 / count($row));
                $this->Cell($w, 6, $cell, 1, 0, ($i === count($row)-1 ? 'C' : 'L'), $fill ? 0 : 1);
            }
            $this->Ln();
            $fill = !$fill;
        }
        $this->Ln(4);
    }
}
?>