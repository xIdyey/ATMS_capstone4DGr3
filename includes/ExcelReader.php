<?php
/**
 * Lightweight Excel Reader for XLSX files
 * Reads .xlsx files using PHP's built-in ZipArchive and XML parsing
 */
class ExcelReader {
    private $file;
    private $sheets = [];
    
    public function __construct($filePath) {
        $this->file = $filePath;
    }
    
    /**
     * Parse XLSX file and return rows from first sheet
     * @return array|false Array of rows or false on error
     */
    public function getRows() {
        if (!file_exists($this->file)) {
            return false;
        }
        
        $zip = new ZipArchive();
        if ($zip->open($this->file) !== true) {
            return false;
        }
        
        // Read shared strings (if exists)
        $sharedStrings = [];
        $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedStringsXml) {
            $xml = simplexml_load_string($sharedStringsXml);
            if ($xml) {
                foreach ($xml->si as $si) {
                    $sharedStrings[] = (string)$si->t;
                }
            }
        }
        
        // Read first worksheet
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        
        if (!$sheetXml) {
            return false;
        }
        
        $xml = simplexml_load_string($sheetXml);
        if (!$xml) {
            return false;
        }
        
        $rows = [];
        $currentRow = 0;
        
        foreach ($xml->sheetData->row as $row) {
            $currentRow = (int)$row['r'];
            $rows[$currentRow] = [];
            
            foreach ($row->c as $cell) {
                $cellRef = (string)$cell['r']; // e.g., "A1", "B2"
                $column = preg_replace('/[0-9]+/', '', $cellRef); // Extract column letter
                $columnIndex = $this->columnLetterToIndex($column);
                
                $value = '';
                
                if (isset($cell->v)) {
                    $cellValue = (string)$cell->v;
                    
                    // Check if it's a shared string
                    if (isset($cell['t']) && (string)$cell['t'] === 's') {
                        $value = isset($sharedStrings[$cellValue]) ? $sharedStrings[$cellValue] : '';
                    } else {
                        $value = $cellValue;
                    }
                }
                
                $rows[$currentRow][$columnIndex] = $value;
            }
            
            // Fill empty cells and sort by column index
            if (!empty($rows[$currentRow])) {
                $maxCol = max(array_keys($rows[$currentRow]));
                for ($i = 0; $i <= $maxCol; $i++) {
                    if (!isset($rows[$currentRow][$i])) {
                        $rows[$currentRow][$i] = '';
                    }
                }
                ksort($rows[$currentRow]);
                $rows[$currentRow] = array_values($rows[$currentRow]);
            }
        }
        
        // Return sequential array of rows
        return array_values(array_filter($rows));
    }
    
    /**
     * Convert column letter (A, B, AA, etc.) to zero-based index
     */
    private function columnLetterToIndex($letter) {
        $letter = strtoupper($letter);
        $index = 0;
        $length = strlen($letter);
        
        for ($i = 0; $i < $length; $i++) {
            $index = $index * 26 + (ord($letter[$i]) - ord('A') + 1);
        }
        
        return $index - 1;
    }
}
