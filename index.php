<?php
/**
 * ADVANCED TRANSLOADER PRO - Pure PHP Implementation
 * Complete file management, direct downloads, statistics tracking
 * No external dependencies • Production-ready • Works on any PHP server with curl
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('memory_limit', '512M');
set_time_limit(0);

// Define directories
define('FILES_DIR', __DIR__ . '/downloads/');
define('TEMP_DIR', __DIR__ . '/temp/');
define('LOG_DIR', __DIR__ . '/logs/');
define('DB_FILE', __DIR__ . '/transloader.db');

// Create directories
foreach ([FILES_DIR, TEMP_DIR, LOG_DIR] as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Initialize session data
if (!isset($_SESSION['stats'])) {
    $_SESSION['stats'] = [
        'total_downloads' => 0,
        'successful_downloads' => 0,
        'failed_downloads' => 0,
        'total_bytes' => 0,
        'download_history' => []
    ];
}

// Initialize simple JSON database
if (!file_exists(DB_FILE)) {
    file_put_contents(DB_FILE, json_encode([
        'downloads' => [],
        'settings' => []
    ]));
}

function getDB() {
    $data = @json_decode(file_get_contents(DB_FILE), true);
    return $data ?: ['downloads' => [], 'settings' => []];
}

function saveDB($data) {
    file_put_contents(DB_FILE, json_encode($data, JSON_PRETTY_PRINT));
}

function logDownload($filename, $url, $success, $filesize = 0) {
    $db = getDB();
    $db['downloads'][] = [
        'timestamp' => time(),
        'filename' => $filename,
        'url' => $url,
        'success' => $success,
        'filesize' => $filesize
    ];
    // Keep only last 100 downloads
    if (count($db['downloads']) > 100) {
        $db['downloads'] = array_slice($db['downloads'], -100);
    }
    saveDB($db);
}

// API Routes
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    switch ($_GET['action']) {
        case 'download_direct':
            $url = trim($_POST['url'] ?? '');
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                echo json_encode(['success' => false, 'error' => 'Invalid URL']);
                exit;
            }
            
            $filename = basename(parse_url($url, PHP_URL_PATH)) ?: 'file_' . time();
            $filename = sanitizeFilename($filename);
            $filepath = FILES_DIR . $filename;
            
            // Check if file already exists
            if (file_exists($filepath)) {
                $info = pathinfo($filepath);
                $counter = 1;
                while (file_exists($info['dirname'] . '/' . $info['filename'] . '_' . $counter . '.' . $info['extension'])) {
                    $counter++;
                }
                $filepath = $info['dirname'] . '/' . $info['filename'] . '_' . $counter . '.' . $info['extension'];
                $filename = basename($filepath);
            }
            
            // Download file
            $fp = fopen($filepath, 'w+');
            if (!$fp) {
                echo json_encode(['success' => false, 'error' => 'Cannot create file']);
                exit;
            }
            
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
            ]);
            
            $result = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            fclose($fp);
            
            if ($result && $httpCode >= 200 && $httpCode < 400 && filesize($filepath) > 0) {
                $filesize = filesize($filepath);
                $_SESSION['stats']['total_downloads']++;
                $_SESSION['stats']['successful_downloads']++;
                $_SESSION['stats']['total_bytes'] += $filesize;
                $_SESSION['stats']['download_history'][] = [
                    'time' => date('Y-m-d H:i:s'),
                    'filename' => $filename,
                    'size' => $filesize,
                    'success' => true
                ];
                logDownload($filename, $url, true, $filesize);
                echo json_encode(['success' => true, 'filename' => $filename, 'size' => formatBytes($filesize)]);
            } else {
                if (file_exists($filepath)) unlink($filepath);
                $_SESSION['stats']['total_downloads']++;
                $_SESSION['stats']['failed_downloads']++;
                $_SESSION['stats']['download_history'][] = [
                    'time' => date('Y-m-d H:i:s'),
                    'filename' => basename($url),
                    'success' => false
                ];
                logDownload($filename, $url, false);
                echo json_encode(['success' => false, 'error' => 'Download failed (HTTP ' . $httpCode . ')']);
            }
            break;
            
        case 'list':
            $files = [];
            $totalSize = 0;
            
            if (!is_dir(FILES_DIR)) {
                echo json_encode(['files' => [], 'total' => '0 B', 'count' => 0]);
                break;
            }
            
            $items = @scandir(FILES_DIR);
            if (!$items) {
                echo json_encode(['files' => [], 'total' => '0 B', 'count' => 0]);
                break;
            }
            
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') continue;
                $path = FILES_DIR . $item;
                if (is_file($path)) {
                    $size = filesize($path);
                    $totalSize += $size;
                    $files[] = [
                        'name' => $item,
                        'size' => formatBytes($size),
                        'rawsize' => $size,
                        'date' => date('Y-m-d H:i', filemtime($path)),
                        'type' => getFileType($item),
                        'isMedia' => isMediaFile($item)
                    ];
                }
            }
            
            usort($files, fn($a, $b) => strcmp($b['date'], $a['date']));
            echo json_encode(['files' => $files, 'total' => formatBytes($totalSize), 'count' => count($files)]);
            break;
            
        case 'delete':
            $filename = sanitizeFilename($_POST['filename'] ?? '');
            $filepath = FILES_DIR . $filename;
            if (file_exists($filepath) && is_file($filepath)) {
                echo json_encode(['success' => unlink($filepath)]);
            } else {
                echo json_encode(['success' => false, 'error' => 'File not found']);
            }
            break;
            
        case 'rename':
            $oldName = sanitizeFilename($_POST['oldname'] ?? '');
            $newName = sanitizeFilename($_POST['newname'] ?? '');
            $oldPath = FILES_DIR . $oldName;
            $newPath = FILES_DIR . $newName;
            
            if (!file_exists($oldPath)) {
                echo json_encode(['success' => false, 'error' => 'File not found']);
            } elseif (file_exists($newPath)) {
                echo json_encode(['success' => false, 'error' => 'File already exists']);
            } elseif (empty($newName)) {
                echo json_encode(['success' => false, 'error' => 'Invalid name']);
            } else {
                echo json_encode(['success' => rename($oldPath, $newPath)]);
            }
            break;
            
        case 'copy':
            $filename = sanitizeFilename($_POST['filename'] ?? '');
            $srcPath = FILES_DIR . $filename;
            $info = pathinfo($filename);
            $newName = $info['filename'] . '_copy' . (isset($info['extension']) ? '.' . $info['extension'] : '');
            $dstPath = FILES_DIR . $newName;
            
            $counter = 1;
            while (file_exists($dstPath)) {
                $newName = $info['filename'] . '_copy' . $counter . (isset($info['extension']) ? '.' . $info['extension'] : '');
                $dstPath = FILES_DIR . $newName;
                $counter++;
            }
            
            if (file_exists($srcPath) && copy($srcPath, $dstPath)) {
                echo json_encode(['success' => true, 'newname' => $newName]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Copy failed']);
            }
            break;
            
        case 'move':
            $filename = sanitizeFilename($_POST['filename'] ?? '');
            $newFolder = sanitizeFilename($_POST['folder'] ?? '');
            $srcPath = FILES_DIR . $filename;
            $dstPath = FILES_DIR . $newFolder . '/' . $filename;
            
            $folderPath = FILES_DIR . $newFolder;
            if (!file_exists($folderPath)) {
                mkdir($folderPath, 0755, true);
            }
            
            if (file_exists($srcPath) && rename($srcPath, $dstPath)) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Move failed']);
            }
            break;
            
        case 'search':
            $query = strtolower($_GET['q'] ?? '');
            $files = [];
            $totalSize = 0;
            
            if (empty($query)) {
                echo json_encode(['files' => [], 'count' => 0]);
                break;
            }
            
            if (!is_dir(FILES_DIR)) {
                echo json_encode(['files' => [], 'count' => 0]);
                break;
            }
            
            foreach (@scandir(FILES_DIR) as $item) {
                if ($item === '.' || $item === '..') continue;
                $path = FILES_DIR . $item;
                if (is_file($path) && stripos($item, $query) !== false) {
                    $size = filesize($path);
                    $files[] = [
                        'name' => $item,
                        'size' => formatBytes($size),
                        'date' => date('Y-m-d H:i', filemtime($path)),
                        'type' => getFileType($item),
                        'isMedia' => isMediaFile($item)
                    ];
                }
            }
            
            usort($files, fn($a, $b) => strcmp($b['date'], $a['date']));
            echo json_encode(['files' => $files, 'count' => count($files)]);
            break;
            
        case 'stats':
            $db = getDB();
            $downloads = $db['downloads'] ?? [];
            
            $totalDownloads = count($downloads);
            $successCount = count(array_filter($downloads, fn($d) => $d['success']));
            $totalBytes = array_sum(array_column($downloads, 'filesize'));
            
            echo json_encode([
                'total_downloads' => $_SESSION['stats']['total_downloads'],
                'successful_downloads' => $_SESSION['stats']['successful_downloads'],
                'failed_downloads' => $_SESSION['stats']['failed_downloads'],
                'total_bytes' => $_SESSION['stats']['total_bytes'],
                'db_downloads' => $totalDownloads,
                'db_success' => $successCount,
                'db_total_bytes' => $totalBytes
            ]);
            break;
            
        case 'history':
            $db = getDB();
            $downloads = array_slice(array_reverse($db['downloads'] ?? []), 0, 50);
            echo json_encode(['history' => $downloads]);
            break;
            
        case 'serve':
            $file = sanitizeFilename($_GET['file'] ?? '');
            $filepath = FILES_DIR . $file;
            
            if (!file_exists($filepath) || !is_file($filepath)) {
                http_response_code(404);
                die('File not found');
            }
            
            $filesize = filesize($filepath);
            $filename = basename($filepath);
            
            header('Content-Type: application/octet-stream');
            header('Content-Length: ' . $filesize);
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            readfile($filepath);
            exit;
            
        case 'preview':
            $file = sanitizeFilename($_GET['file'] ?? '');
            $filepath = FILES_DIR . $file;
            
            if (!file_exists($filepath) || !is_file($filepath)) {
                http_response_code(404);
                die('File not found');
            }
            
            $ext = strtolower(pathinfo($filepath, PATHINFO_EXTENSION));
            
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                header('Content-Type: image/' . ($ext === 'jpg' ? 'jpeg' : $ext));
                readfile($filepath);
            } elseif (in_array($ext, ['mp4', 'webm', 'avi', 'mov'])) {
                header('Content-Type: video/' . ($ext === 'avi' ? 'x-msvideo' : $ext));
                readfile($filepath);
            } elseif (in_array($ext, ['mp3', 'wav', 'm4a', 'ogg'])) {
                header('Content-Type: audio/' . ($ext === 'm4a' ? 'mp4' : ($ext === 'ogg' ? 'ogg' : $ext)));
                readfile($filepath);
            } else {
                header('Content-Type: application/octet-stream');
                readfile($filepath);
            }
            exit;
    }
    exit;
}

// Helper functions
function formatBytes($b, $p = 2) {
    $u = ['B','KB','MB','GB','TB'];
    for ($i=0; $b>1024 && $i<4; $i++) $b/=1024;
    return round($b, $p) . ' ' . $u[$i];
}

function sanitizeFilename($f) {
    $f = preg_replace('/[^a-zA-Z0-9._\- ]/', '_', $f);
    $f = preg_replace('/\.{2,}/', '.', $f);
    $f = trim($f, '.');
    return $f;
}

function isMediaFile($f) {
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm', 'mp3', 'm4a', 'avi', 'mov', 'mkv', 'wav', 'ogg']);
}

function getFileType($f) {
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $types = [
        'video' => ['mp4', 'webm', 'avi', 'mov', 'mkv'],
        'audio' => ['mp3', 'm4a', 'wav', 'ogg'],
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
        'document' => ['pdf', 'doc', 'docx', 'txt', 'xls', 'xlsx']
    ];
    foreach ($types as $type => $exts) {
        if (in_array($ext, $exts)) return $type;
    }
    return 'file';
}

function getFileIcon($type) {
    $icons = [
        'video' => '🎬',
        'audio' => '🎵',
        'image' => '🖼️',
        'document' => '📄',
        'file' => '📦'
    ];
    return $icons[$type] ?? '📦';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advanced Transloader Pro</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        :root {
            --bg-1: #cfd7eb;
            --bg-2: #e6f39e;
            --bg-3: #e4d5ea;
            --accent: #c8a8ff;
            --accent-light: #a78bfa;
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --text: #f8fafc;
            --text-dim: #cbd5e1;
            --text-muted: #94a3b8;
            --border: #1e293b;
            --glass: rgba(15, 23, 42, 0.4);
        }
        
        html {
            scroll-behavior: smooth;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Helvetica Neue', sans-serif;
            background: linear-gradient(135deg, var(--bg-1) 0%, #0f1423 50%, #0a1120 100%);
            color: var(--text);
            display: flex;
            min-height: 100vh;
            letter-spacing: -0.3px;
            background-attachment: fixed;
        }
        
        .sidebar {
            width: 280px;
            background: var(--glass);
            backdrop-filter: blur(20px);
            border-right: 1px solid rgba(124, 58, 237, 0.1);
            padding: 40px 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 100;
        }
        
        .sidebar::-webkit-scrollbar {
            width: 6px;
        }
        
        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(124, 58, 237, 0.2);
            border-radius: 3px;
        }
        
        .logo {
            padding: 0 24px 40px;
            font-size: 1.4rem;
            font-weight: 800;
            background: linear-gradient(135deg, #a78bfa, #c084fc);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -1px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .nav-item {
            padding: 16px 24px;
            color: var(--text-muted);
            cursor: pointer;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            gap: 14px;
            border-left: 3px solid transparent;
            margin: 0 12px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.95rem;
        }
        
        .nav-item:hover {
            color: var(--text);
            background: rgba(124, 58, 237, 0.08);
            border-left-color: rgba(124, 58, 237, 0.3);
            padding-left: 26px;
        }
        
        .nav-item.active {
            background: rgba(124, 58, 237, 0.15);
            color: var(--accent-light);
            border-left-color: var(--accent);
        }
        
        .main {
            flex: 1;
            margin-left: 280px;
            padding: 50px 40px;
            background: linear-gradient(to bottom, transparent, rgba(124, 58, 237, 0.02));
        }
        
        .page {
            display: none;
        }
        
        .page.active {
            display: block;
            animation: pageEnter 0.5s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        @keyframes pageEnter {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .page-header {
            margin-bottom: 50px;
        }
        
        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 12px;
            background: linear-gradient(135deg, #a78bfa 0%, #c084fc 50%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .page-subtitle {
            color: var(--text-muted);
            font-size: 1rem;
        }
        
        .card {
            background: var(--glass);
            backdrop-filter: blur(20px);
            border-radius: 18px;
            padding: 32px;
            border: 1px solid rgba(124, 58, 237, 0.1);
            margin-bottom: 28px;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .card:hover {
            border-color: rgba(124, 58, 237, 0.2);
            transform: translateY(-4px);
            box-shadow: 0 20px 50px rgba(124, 58, 237, 0.1);
        }
        
        .card-title {
            font-size: 1.35rem;
            font-weight: 600;
            margin-bottom: 24px;
            color: var(--text);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }
        
        .stat-card {
            background: linear-gradient(135deg, rgba(124, 58, 237, 0.05), rgba(124, 58, 237, 0.02));
            backdrop-filter: blur(10px);
            border: 1px solid rgba(124, 58, 237, 0.15);
            border-radius: 16px;
            padding: 28px;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .stat-card:hover {
            border-color: rgba(124, 58, 237, 0.3);
            transform: translateY(-6px);
            box-shadow: 0 15px 40px rgba(124, 58, 237, 0.15);
        }
        
        .stat-value {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, var(--accent-light), #e9d5ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 8px;
        }
        
        .stat-label {
            color: var(--text-muted);
            font-size: 0.9rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        input[type="text"],
        input[type="url"] {
            width: 100%;
            padding: 16px 20px;
            background: rgba(255, 255, 255, 0.05);
            border: 1.5px solid rgba(124, 58, 237, 0.2);
            border-radius: 12px;
            color: var(--text);
            font-size: 1rem;
            margin-bottom: 14px;
            transition: all 0.3s;
            font-family: inherit;
        }
        
        input::placeholder {
            color: var(--text-muted);
            opacity: 0.6;
        }
        
        input:focus {
            outline: none;
            border-color: var(--accent);
            background: rgba(124, 58, 237, 0.08);
            box-shadow: 0 0 20px rgba(124, 58, 237, 0.15);
        }
        
        .btn {
            padding: 14px 32px;
            background: linear-gradient(135deg, #a78bfa 0%, #7c3aed 50%, #6d28d9 100%);
            border: none;
            border-radius: 12px;
            color: white;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
            letter-spacing: 0.3px;
        }
        
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 35px rgba(124, 58, 237, 0.35);
        }
        
        .btn:active {
            transform: translateY(-1px);
        }
        
        .btn-small {
            padding: 10px 18px;
            font-size: 0.85rem;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #f87171 0%, #ef4444 50%, #dc2626 100%);
        }
        
        .btn-danger:hover {
            box-shadow: 0 12px 35px rgba(239, 68, 68, 0.3);
        }
        
        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
        }
        
        .file-grid {
            display: grid;
            gap: 14px;
        }
        
        .file-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 18px 20px;
            background: rgba(124, 58, 237, 0.06);
            border-radius: 12px;
            border: 1px solid rgba(124, 58, 237, 0.12);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .file-item:hover {
            border-color: rgba(124, 58, 237, 0.25);
            background: rgba(124, 58, 237, 0.1);
            transform: translateX(6px);
        }
        
        .file-info {
            flex: 1;
        }
        
        .file-name {
            font-weight: 600;
            margin-bottom: 6px;
            word-break: break-all;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .file-meta {
            font-size: 0.85rem;
            color: var(--text-muted);
            display: flex;
            gap: 18px;
        }
        
        .file-actions {
            display: flex;
            gap: 8px;
        }
        
        .icon-btn {
            width: 38px;
            height: 38px;
            padding: 0;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(124, 58, 237, 0.1);
            border: 1px solid rgba(124, 58, 237, 0.2);
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-size: 1.1rem;
        }
        
        .icon-btn:hover {
            background: rgba(124, 58, 237, 0.2);
            border-color: var(--accent);
            transform: translateY(-2px);
        }
        
        .toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: var(--glass);
            backdrop-filter: blur(20px);
            padding: 16px 24px;
            border-radius: 12px;
            border: 1px solid rgba(124, 58, 237, 0.3);
            display: none;
            box-shadow: 0 12px 40px rgba(124, 58, 237, 0.2);
            z-index: 1000;
            font-weight: 500;
        }
        
        .toast.show {
            display: block;
            animation: toastSlide 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        @keyframes toastSlide {
            from { transform: translateX(400px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        .empty-state {
            text-align: center;
            padding: 80px 20px;
            color: var(--text-muted);
        }
        
        .empty-state::before {
            content: '📭';
            display: block;
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(124, 58, 237, 0.2);
            border-top-color: var(--accent);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .filter-buttons {
            display: flex;
            gap: 12px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 10px 18px;
            background: rgba(124, 58, 237, 0.08);
            border: 1.5px solid rgba(124, 58, 237, 0.15);
            border-radius: 10px;
            color: var(--text);
            cursor: pointer;
            transition: all 0.3s;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .filter-btn:hover {
            border-color: rgba(124, 58, 237, 0.3);
            background: rgba(124, 58, 237, 0.12);
        }
        
        .filter-btn.active {
            background: linear-gradient(135deg, rgba(167, 139, 250, 0.3), rgba(124, 58, 237, 0.2));
            border-color: var(--accent);
            color: var(--accent-light);
            box-shadow: 0 0 15px rgba(124, 58, 237, 0.2);
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        
        .modal.show {
            display: flex;
        }
        
        .modal-content {
            background: var(--glass);
            backdrop-filter: blur(20px);
            border-radius: 18px;
            padding: 32px;
            max-width: 600px;
            width: 90%;
            border: 1px solid rgba(124, 58, 237, 0.2);
            animation: modalBounce 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        @keyframes modalBounce {
            from { transform: translateY(-50px) scale(0.95); opacity: 0; }
            to { transform: translateY(0) scale(1); opacity: 1; }
        }
        
        .progress-bar {
            width: 100%;
            height: 8px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 10px;
            overflow: hidden;
            margin: 12px 0;
            border: 1px solid rgba(124, 58, 237, 0.1);
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--accent), var(--accent-light));
            transition: width 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(124, 58, 237, 0.4);
        }
        
        .download-item {
            background: rgba(124, 58, 237, 0.08);
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 14px;
            border: 1px solid rgba(124, 58, 237, 0.15);
            transition: all 0.3s;
        }
        
        .download-item:hover {
            border-color: rgba(124, 58, 237, 0.3);
            background: rgba(124, 58, 237, 0.12);
        }
        
        .download-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
        }
        
        .download-name {
            font-weight: 600;
            color: var(--text);
        }
        
        .status-badge {
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-success {
            background: rgba(16, 185, 129, 0.2);
            color: #6ee7b7;
        }
        
        .status-error {
            background: rgba(239, 68, 68, 0.2);
            color: #fca5a5;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
                padding: 20px 0;
                border-right: none;
                border-bottom: 1px solid rgba(124, 58, 237, 0.1);
                display: flex;
            }
            
            .logo {
                padding: 16px 24px;
                font-size: 1.2rem;
                flex-shrink: 0;
            }
            
            .nav-item {
                flex: 1;
                padding: 14px 16px;
                margin: 0;
                border-radius: 0;
                border-left: none;
                border-bottom: 2px solid transparent;
                text-align: center;
                justify-content: center;
                gap: 8px;
                flex-direction: column;
            }
            
            .main {
                margin-left: 0;
                padding: 24px 16px;
            }
            
            .page-title {
                font-size: 1.8rem;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 16px;
            }
            
            .file-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .file-actions {
                width: 100%;
                justify-content: flex-end;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">🚀 Transloader</div>
        <div class="nav-item active" data-page="download">
            <span>📥</span> Download
        </div>
        <div class="nav-item" data-page="library">
            <span>📁</span> Library
        </div>
        <div class="nav-item" data-page="history">
            <span>📜</span> History
        </div>
        <div class="nav-item" data-page="stats">
            <span>📊</span> Statistics
        </div>
    </div>

    <div class="main">
        <!-- Download Page -->
        <div class="page active" id="page-download">
            <div class="page-header">
                <h1 class="page-title">Download Files</h1>
                <p class="page-subtitle">Download any file directly from the internet</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value" id="totalDlCount">0</div>
                    <div class="stat-label">Total Downloads</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="successDlCount">0</div>
                    <div class="stat-label">Successful</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="failedDlCount">0</div>
                    <div class="stat-label">Failed</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="totalBandwidth">0 B</div>
                    <div class="stat-label">Total Size</div>
                </div>
            </div>

            <div class="card">
                <h2 class="card-title">📥 Direct Download</h2>
                <input type="url" id="downloadUrl" placeholder="Enter file URL (https://...)">
                <button class="btn" onclick="startDownload()">Start Download</button>
                <div id="downloadStatus" style="display: none; margin-top: 20px;">
                    <div class="progress-bar">
                        <div class="progress-fill" id="progressFill" style="width: 0%"></div>
                    </div>
                    <p id="downloadMessage" style="color: var(--text-muted); font-size: 0.9rem; margin-top: 10px;"></p>
                </div>
            </div>
        </div>

        <!-- Library Page -->
        <div class="page" id="page-library">
            <div class="page-header">
                <h1 class="page-title">Media Library</h1>
                <p class="page-subtitle">Manage your downloaded files</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value" id="fileCount">0</div>
                    <div class="stat-label">Total Files</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="storageUsed">0 B</div>
                    <div class="stat-label">Storage Used</div>
                </div>
            </div>

            <div class="card">
                <h2 class="card-title">🔍 Search & Filter</h2>
                <input type="text" id="searchInput" placeholder="Search files..." oninput="debounceSearch()">
                <div class="filter-buttons">
                    <button class="filter-btn active" onclick="filterByType('all')">All</button>
                    <button class="filter-btn" onclick="filterByType('video')">Videos</button>
                    <button class="filter-btn" onclick="filterByType('audio')">Audio</button>
                    <button class="filter-btn" onclick="filterByType('image')">Images</button>
                    <button class="filter-btn" onclick="filterByType('document')">Documents</button>
                </div>
            </div>

            <div class="card">
                <h2 class="card-title">📂 Files</h2>
                <div class="file-grid" id="filesContainer"></div>
            </div>
        </div>

        <!-- History Page -->
        <div class="page" id="page-history">
            <div class="page-header">
                <h1 class="page-title">Download History</h1>
                <p class="page-subtitle">View all download records</p>
            </div>

            <div class="card">
                <h2 class="card-title">📜 Recent Downloads</h2>
                <div id="historyContainer"></div>
            </div>
        </div>

        <!-- Stats Page -->
        <div class="page" id="page-stats">
            <div class="page-header">
                <h1 class="page-title">Statistics</h1>
                <p class="page-subtitle">Download analytics and insights</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value" id="statTotal">0</div>
                    <div class="stat-label">Total Downloads</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="statSuccess">0</div>
                    <div class="stat-label">Successful</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="statFailed">0</div>
                    <div class="stat-label">Failed</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="statBytes">0 GB</div>
                    <div class="stat-label">Total Bandwidth</div>
                </div>
            </div>

            <div class="card">
                <h2 class="card-title">📈 Overview</h2>
                <div id="statsOverview" style="line-height: 2; color: var(--text-muted);"></div>
            </div>
        </div>
    </div>

    <div id="toast" class="toast"></div>

    <!-- Rename Modal -->
    <div id="renameModal" class="modal">
        <div class="modal-content">
            <h2 style="margin-bottom: 20px; color: var(--text);">Rename File</h2>
            <input type="text" id="renameInput" placeholder="Enter new filename">
            <div style="display: flex; gap: 10px; margin-top: 20px;">
                <button class="btn" onclick="confirmRename()">Rename</button>
                <button class="btn" onclick="closeModal()" style="background: rgba(124, 58, 237, 0.2);">Cancel</button>
            </div>
        </div>
    </div>

    <script>
        let currentFile = null;
        let currentFilter = 'all';
        let searchTimeout;
        let allFiles = [];

        // Initialize
        document.addEventListener('DOMContentLoaded', () => {
            initNavigation();
            loadFiles();
            updateStats();
            loadHistory();
        });

        // Navigation
        function initNavigation() {
            document.querySelectorAll('.nav-item').forEach(item => {
                item.addEventListener('click', () => {
                    const page = item.dataset.page;
                    
                    document.querySelectorAll('.nav-item').forEach(i => i.classList.remove('active'));
                    item.classList.add('active');
                    
                    document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
                    document.getElementById('page-' + page).classList.add('active');
                    
                    if (page === 'library') loadFiles();
                    if (page === 'history') loadHistory();
                    if (page === 'stats') updateStats();
                });
            });
        }

        // Download functionality
        async function startDownload() {
            const url = document.getElementById('downloadUrl').value.trim();
            if (!url) {
                showToast('Enter a valid URL');
                return;
            }

            const statusDiv = document.getElementById('downloadStatus');
            const msgDiv = document.getElementById('downloadMessage');
            statusDiv.style.display = 'block';
            msgDiv.textContent = 'Starting download...';

            const formData = new FormData();
            formData.append('url', url);

            try {
                const response = await fetch('?action=download_direct', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();

                if (data.success) {
                    msgDiv.textContent = `✅ Downloaded: ${data.filename} (${data.size})`;
                    showToast(`Downloaded: ${data.filename}`);
                    document.getElementById('downloadUrl').value = '';
                    updateStats();
                    setTimeout(loadFiles, 500);
                } else {
                    msgDiv.textContent = `❌ Error: ${data.error}`;
                    showToast('Download failed: ' + data.error);
                }
            } catch (e) {
                msgDiv.textContent = `❌ Error: ${e.message}`;
                showToast('Error: ' + e.message);
            }
        }

        // File operations
        async function loadFiles() {
            const response = await fetch('?action=list');
            const data = await response.json();
            allFiles = data.files;
            
            document.getElementById('fileCount').textContent = data.count;
            document.getElementById('storageUsed').textContent = data.total;

            renderFiles(allFiles);
        }

        function renderFiles(files) {
            const container = document.getElementById('filesContainer');
            
            if (files.length === 0) {
                container.innerHTML = '<div class="empty-state">No files downloaded yet</div>';
                return;
            }

            container.innerHTML = files.map(f => `
                <div class="file-item">
                    <div class="file-info">
                        <div class="file-name">
                            <span>${getFileIcon(f.type)}</span>
                            ${escapeHtml(f.name)}
                        </div>
                        <div class="file-meta">
                            <span>📦 ${f.size}</span>
                            <span>📅 ${f.date}</span>
                            <span>📋 ${f.type}</span>
                        </div>
                    </div>
                    <div class="file-actions">
                        ${f.isMedia ? `<button class="icon-btn" onclick="playMedia('${escapeHtml(f.name)}')" title="Play">▶️</button>` : ''}
                        <button class="icon-btn" onclick="downloadFile('${escapeHtml(f.name)}')" title="Download">⬇️</button>
                        <button class="icon-btn" onclick="openRename('${escapeHtml(f.name)}')" title="Rename">✏️</button>
                        <button class="icon-btn" onclick="copyFile('${escapeHtml(f.name)}')" title="Copy">📋</button>
                        <button class="icon-btn btn-danger" onclick="deleteFile('${escapeHtml(f.name)}')" title="Delete">🗑️</button>
                    </div>
                </div>
            `).join('');
        }

        function filterByType(type) {
            currentFilter = type;
            document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            filterFiles();
        }

        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(filterFiles, 300);
        }

        function filterFiles() {
            const query = document.getElementById('searchInput').value.toLowerCase();
            let filtered = allFiles;

            if (currentFilter !== 'all') {
                filtered = filtered.filter(f => f.type === currentFilter);
            }

            if (query) {
                filtered = filtered.filter(f => f.name.toLowerCase().includes(query));
            }

            renderFiles(filtered);
        }

        async function downloadFile(filename) {
            window.open(`?action=serve&file=${encodeURIComponent(filename)}`, '_blank');
        }

        async function deleteFile(filename) {
            if (!confirm(`Delete ${filename}?`)) return;

            const formData = new FormData();
            formData.append('filename', filename);

            const response = await fetch('?action=delete', { method: 'POST', body: formData });
            const data = await response.json();

            if (data.success) {
                showToast('File deleted');
                loadFiles();
            } else {
                showToast('Delete failed');
            }
        }

        function openRename(filename) {
            currentFile = filename;
            document.getElementById('renameInput').value = filename;
            document.getElementById('renameModal').classList.add('show');
        }

        function closeModal() {
            document.getElementById('renameModal').classList.remove('show');
        }

        async function confirmRename() {
            const newName = document.getElementById('renameInput').value.trim();
            if (!newName || !currentFile) return;

            const formData = new FormData();
            formData.append('oldname', currentFile);
            formData.append('newname', newName);

            const response = await fetch('?action=rename', { method: 'POST', body: formData });
            const data = await response.json();

            if (data.success) {
                showToast('File renamed');
                closeModal();
                loadFiles();
            } else {
                showToast('Rename failed: ' + (data.error || 'Unknown error'));
            }
        }

        async function copyFile(filename) {
            const formData = new FormData();
            formData.append('filename', filename);

            const response = await fetch('?action=copy', { method: 'POST', body: formData });
            const data = await response.json();

            if (data.success) {
                showToast(`Copied as: ${data.newname}`);
                loadFiles();
            } else {
                showToast('Copy failed');
            }
        }

        function playMedia(filename) {
            const url = `?action=preview&file=${encodeURIComponent(filename)}`;
            const win = window.open('', '_blank');
            const ext = filename.split('.').pop().toLowerCase();
            
            if (['mp4', 'webm', 'avi', 'mov'].includes(ext)) {
                win.document.write(`<video controls autoplay style="width:100%;height:100vh;" src="${url}"></video>`);
            } else {
                win.document.write(`<audio controls autoplay style="width:100%;" src="${url}"></audio>`);
            }
        }

        async function loadHistory() {
            const response = await fetch('?action=history');
            const data = await response.json();
            const container = document.getElementById('historyContainer');

            if (data.history.length === 0) {
                container.innerHTML = '<div class="empty-state">No download history</div>';
                return;
            }

            container.innerHTML = data.history.map((h, i) => `
                <div class="download-item">
                    <div class="download-header">
                        <div>
                            <strong>${h.filename}</strong>
                            <span style="color: var(--text-muted); font-size: 0.85rem; display: block; margin-top: 4px;">
                                ${new Date(h.timestamp * 1000).toLocaleString()}
                            </span>
                        </div>
                        <span class="status-badge status-${h.success ? 'success' : 'error'}">
                            ${h.success ? '✅ Success' : '❌ Failed'}
                        </span>
                    </div>
                    <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 10px;">
                        Size: ${h.filesize > 0 ? (h.filesize / 1024 / 1024).toFixed(2) + ' MB' : 'Unknown'}
                    </div>
                </div>
            `).join('');
        }

        async function updateStats() {
            const response = await fetch('?action=stats');
            const stats = await response.json();

            document.getElementById('totalDlCount').textContent = stats.total_downloads;
            document.getElementById('successDlCount').textContent = stats.successful_downloads;
            document.getElementById('failedDlCount').textContent = stats.failed_downloads;
            document.getElementById('totalBandwidth').textContent = formatBytes(stats.total_bytes);

            document.getElementById('statTotal').textContent = stats.total_downloads;
            document.getElementById('statSuccess').textContent = stats.successful_downloads;
            document.getElementById('statFailed').textContent = stats.failed_downloads;
            document.getElementById('statBytes').textContent = (stats.total_bytes / 1024 / 1024 / 1024).toFixed(2) + ' GB';

            const successRate = stats.total_downloads > 0 
                ? ((stats.successful_downloads / stats.total_downloads) * 100).toFixed(1)
                : 0;
            
            document.getElementById('statsOverview').innerHTML = `
                <strong>Success Rate:</strong> ${successRate}% <br>
                <strong>Database Records:</strong> ${stats.db_downloads} downloads <br>
                <strong>Total Files:</strong> ${allFiles.length} files <br>
                <strong>Session Active:</strong> Yes
            `;
        }

        function formatBytes(bytes) {
            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
            let size = bytes;
            let unitIdx = 0;
            while (size > 1024 && unitIdx < units.length - 1) {
                size /= 1024;
                unitIdx++;
            }
            return size.toFixed(2) + ' ' + units[unitIdx];
        }

        function getFileIcon(type) {
            const icons = {
                'video': '🎬',
                'audio': '🎵',
                'image': '🖼️',
                'document': '📄',
                'file': '📦'
            };
            return icons[type] || '📦';
        }

        function showToast(msg) {
            const toast = document.getElementById('toast');
            toast.textContent = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 3000);
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        window.onclick = (e) => {
            const modal = document.getElementById('renameModal');
            if (e.target === modal) closeModal();
        };
    </script>
</body>
</html>
