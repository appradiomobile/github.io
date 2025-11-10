<?php
/**
 * Proxy PHP para Imagens do Google Drive
 * 
 * Resolve problemas de CORS e autenticação do Google Drive
 * Uso: drive_image.php?id=DRIVE_ID
 */

// Verificar se o ID foi fornecido
if (!isset($_GET['id'])) {
    http_response_code(400);
    echo "Missing id parameter";
    exit;
}

// Sanitizar o Drive ID (apenas caracteres alfanuméricos, hífens e underscores)
$id = preg_replace('/[^0-9A-Za-z_\-]/', '', $_GET['id']);

if (empty($id)) {
    http_response_code(400);
    echo "Invalid id parameter";
    exit;
}

// URL base do Google Drive
$base = "https://drive.google.com/uc?export=download&id={$id}";

/**
 * Função para buscar imagem do Google Drive via cURL
 */
function fetch_drive($url) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36");
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $resp = curl_exec($ch);
    
    if ($resp === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['error' => $err];
    }
    
    $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $header = substr($resp, 0, $header_size);
    $body = substr($resp, $header_size);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    curl_close($ch);
    
    return [
        'header' => $header,
        'body' => $body,
        'code' => $http_code
    ];
}

// Primeira tentativa de buscar a imagem
$r = fetch_drive($base);

if (isset($r['error'])) {
    http_response_code(502);
    echo "Erro ao buscar imagem do Drive: " . htmlspecialchars($r['error']);
    exit;
}

// Detectar Content-Type
$contentType = 'application/octet-stream';
if (preg_match('/Content-Type:\s*([^\r\n;]+)/i', $r['header'], $m)) {
    $contentType = trim($m[1]);
}

// Verificar se o Google retornou HTML ao invés da imagem
// Isso acontece quando o arquivo precisa de confirmação (arquivos maiores)
$isHtml = (
    stripos($r['body'], '<!doctype') !== false ||
    stripos($r['body'], '<html') !== false ||
    stripos($r['body'], 'confirm=') !== false
);

if ($isHtml) {
    // Tentar extrair o token de confirmação da página HTML
    if (preg_match('/confirm=([0-9A-Za-z_\-]+)/i', $r['body'], $m2)) {
        $confirm = $m2[1];
        $newUrl = "https://drive.google.com/uc?export=download&id={$id}&confirm={$confirm}";
        
        // Segunda tentativa com o token de confirmação
        $r = fetch_drive($newUrl);
        
        if (isset($r['error'])) {
            http_response_code(502);
            echo "Erro ao buscar imagem (com confirmação): " . htmlspecialchars($r['error']);
            exit;
        }
        
        // Atualizar Content-Type
        if (preg_match('/Content-Type:\s*([^\r\n;]+)/i', $r['header'], $m)) {
            $contentType = trim($m[1]);
        }
    } else {
        // Não conseguimos obter o binário da imagem
        http_response_code(403);
        echo "Drive retornou HTML. Verifique se o arquivo está público e com compartilhamento 'Qualquer pessoa com o link'.";
        exit;
    }
}

// Verificar se ainda é HTML após a segunda tentativa
if (stripos($r['body'], '<!doctype') !== false || stripos($r['body'], '<html') !== false) {
    http_response_code(403);
    echo "Não foi possível obter a imagem. Verifique as permissões de compartilhamento no Google Drive.";
    exit;
}

// Enviar headers apropriados
header("Cache-Control: public, max-age=86400"); // Cache por 24 horas
header("Content-Type: " . $contentType);
header("Access-Control-Allow-Origin: *"); // Permitir CORS

// Enviar a imagem
echo $r['body'];
exit;
