<?php
// Extensions à compter
$extensions = ['php', 'js', 'css', 'html'];
$total_lines = 0;
$file_count = 0;

function countLines($dir, $extensions, &$total_lines, &$file_count) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    
    echo "<pre><strong>Scan des fichiers :</strong><br>";
    
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $ext = pathinfo($file->getFilename(), PATHINFO_EXTENSION);
            
            // On ignore ce fichier de comptage lui-même pour ne pas fausser
            if ($file->getFilename() == basename(__FILE__)) continue;

            if (in_array($ext, $extensions)) {
                // Compter les lignes
                $lines = count(file($file->getPathname()));
                $total_lines += $lines;
                $file_count++;
                echo str_pad($lines, 5, "0", STR_PAD_LEFT) . " lignes | " . $file->getFilename() . "<br>";
            }
        }
    }
    echo "</pre>";
}

countLines('.', $extensions, $total_lines, $file_count);

echo "<hr>";
echo "<h1 style='color:#00ff7f; font-family:Arial; background:#1e1e2d; padding:20px;'>";
echo "Total : " . number_format($total_lines) . " lignes de code";
echo "</h1>";
echo "<h3>Répartis dans $file_count fichiers.</h3>";
?>