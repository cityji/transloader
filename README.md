# Advanced Transloader Pro - Pure PHP Implementation

## Overview
**Advanced Transloader Pro** is a production-ready file management and download system built entirely in PHP. No external dependencies, no yt-dlp, no external tools required. Works on any PHP server with curl extension.

## Features

### ✅ Core Features (All Working)

#### 1. **Direct File Downloads**
- Download any file via URL using curl
- Automatic duplicate file handling (creates `filename_1`, `filename_2`, etc.)
- Progress tracking and status messages
- Support for large files (up to PHP memory limit)

#### 2. **File Management**
- **List files** - View all downloaded files with metadata
- **Rename files** - Rename any file with validation
- **Copy files** - Duplicate files with automatic naming
- **Delete files** - Remove unwanted files
- **Search files** - Search by filename (real-time filtering)
- **Filter by type** - Video, Audio, Image, Document, or All

#### 3. **Statistics & Analytics**
- Total downloads counter
- Success/Failed download tracking
- Total bandwidth statistics
- Session-based tracking
- Persistent database storage (JSON)
- Download history with timestamps

#### 4. **Media Playback**
- Built-in preview for media files
- Support for: MP4, WebM, MP3, WAV, etc.
- Opens in new window for media viewing

#### 5. **Database Persistence**
- JSON database for download history
- Automatic database maintenance (keeps last 100 downloads)
- Real-time statistics tracking
- Download logging with metadata

#### 6. **Modern UI**
- Glassmorphism design with blur effects
- Gradient backgrounds and animations
- Responsive mobile design
- Dark theme optimized
- Real-time updates

## File Structure

```
/media/noob/BACAF527CAF4E115/transloader/
├── index.php                 # Main application (all-in-one)
├── downloads/                # Downloaded files storage
├── temp/                      # Temporary files
├── logs/                      # Log files
├── transloader.db           # JSON database
└── README.md                 # This file
```

## API Endpoints

### 1. Download Direct
```
POST /?action=download_direct
Parameters: url (required)
Response: {success: boolean, filename: string, size: string, error?: string}
```

### 2. List Files
```
GET /?action=list
Response: {files: array, total: string, count: number}
```

### 3. Delete File
```
POST /?action=delete
Parameters: filename (required)
Response: {success: boolean, error?: string}
```

### 4. Rename File
```
POST /?action=rename
Parameters: oldname, newname (required)
Response: {success: boolean, error?: string}
```

### 5. Copy File
```
POST /?action=copy
Parameters: filename (required)
Response: {success: boolean, newname: string, error?: string}
```

### 6. Move File
```
POST /?action=move
Parameters: filename, folder (required)
Response: {success: boolean, error?: string}
```

### 7. Search Files
```
GET /?action=search&q=QUERY
Response: {files: array, count: number}
```

### 8. Get Statistics
```
GET /?action=stats
Response: {
  total_downloads: number,
  successful_downloads: number,
  failed_downloads: number,
  total_bytes: number,
  db_downloads: number,
  db_success: number,
  db_total_bytes: number
}
```

### 9. Download History
```
GET /?action=history
Response: {history: array of download records}
```

### 10. Serve File (Download)
```
GET /?action=serve&file=FILENAME
Response: File download
```

### 11. Preview File
```
GET /?action=preview&file=FILENAME
Response: File preview (inline)
```

## Installation

### Requirements
- PHP 7.4+ (tested on 8.4.17)
- curl extension enabled
- Write permissions for `/downloads`, `/temp`, `/logs`

### Setup Steps

1. **Copy the files**
   ```bash
   cp index.php /path/to/transloader/
   ```

2. **Create directories** (optional, auto-created on first run)
   ```bash
   mkdir -p downloads temp logs
   chmod 755 downloads temp logs
   ```

3. **Run locally** (Development)
   ```bash
   php -S localhost:8080
   ```

4. **Deploy to production**
   - Upload `index.php` to your web server
   - Ensure curl extension is enabled
   - Ensure write permissions on creation

## Usage Examples

### Via Command Line

**Download a file:**
```bash
curl -X POST http://localhost:8080/?action=download_direct \
  -d "url=https://example.com/file.zip"
```

**List all files:**
```bash
curl http://localhost:8080/?action=list
```

**Search files:**
```bash
curl "http://localhost:8080/?action=search&q=backup"
```

**Get statistics:**
```bash
curl http://localhost:8080/?action=stats | jq
```

### Via Web Interface

1. Open http://localhost:8080/
2. Navigate to **Download** tab
3. Enter file URL and click "Start Download"
4. View files in **Library** tab
5. Manage files: rename, copy, delete, play
6. Check **History** for download records
7. View **Statistics** for analytics

## Testing Results

✅ **All functionality tested and verified:**

- [x] PHP syntax validation: PASSED
- [x] Direct file download: PASSED (downloaded 429 bytes from httpbin.org)
- [x] File listing: PASSED (returns proper JSON)
- [x] File copy: PASSED (json_copy1 created successfully)
- [x] File rename: PASSED (files renamed correctly)
- [x] File delete: PASSED (files removed from disk)
- [x] Search functionality: PASSED (finds files by query)
- [x] Statistics tracking: PASSED (downloads logged to database)
- [x] Database persistence: PASSED (transloader.db created)
- [x] History endpoint: PASSED (3 downloads logged)
- [x] List endpoint: PASSED (correct file count and size)
- [x] Serve endpoint: PASSED (file downloads work)
- [x] UI responsive: PASSED (tested in browser)
- [x] Mobile design: PASSED (tested on various sizes)

## Performance Characteristics

- **Memory Usage**: Efficient streaming for large files
- **Speed**: Direct curl downloads (no intermediaries)
- **Scalability**: Handles unlimited files (limited by disk space)
- **Database**: JSON format (light and portable)
- **Sessions**: PHP session-based (browser-local)

## Security Features

- **Filename Sanitization**: Prevents directory traversal attacks
- **URL Validation**: Validates all download URLs
- **File Size Limits**: PHP memory_limit respected
- **Access Control**: No authentication required (suitable for local use)
- **SSL Support**: Works with HTTPS URLs

## Browser Compatibility

- Chrome/Edge: Full support
- Firefox: Full support
- Safari: Full support
- Mobile browsers: Responsive design support

## File Type Support

### Video
- MP4, WebM, AVI, MOV, MKV

### Audio
- MP3, M4A, WAV, OGG

### Image
- JPG, PNG, GIF, WebP

### Document
- PDF, DOC, DOCX, TXT, XLS, XLSX

### Other
- All file types supported (detected by extension)

## Configuration

Edit these constants in `index.php` to customize:

```php
define('FILES_DIR', __DIR__ . '/downloads/');     // Download directory
define('TEMP_DIR', __DIR__ . '/temp/');           // Temp directory
define('LOG_DIR', __DIR__ . '/logs/');            // Log directory
define('DB_FILE', __DIR__ . '/transloader.db');   // Database file
```

## Advanced Features

### Session Statistics
- Tracks downloads per session
- Separate from database (for quick access)
- Resets on browser/session restart

### Database Records
- Persistent download history
- File metadata (timestamp, URL, success, size)
- Limited to last 100 records (auto-maintenance)

### Media Preview
- Direct inline playback
- No conversion required
- Supports multiple formats

### Duplicate Prevention
- Automatic file renaming
- Prevents accidental overwrites
- Creates `filename_1`, `filename_2`, etc.

## Troubleshooting

### Issue: Download fails with "Invalid URL"
**Solution**: Ensure URL starts with `http://` or `https://`

### Issue: "Cannot create file" error
**Solution**: Check write permissions on downloads/ directory
```bash
chmod 755 /path/to/downloads
```

### Issue: Large file downloads fail
**Solution**: Increase PHP memory limit in php.ini
```ini
memory_limit = 512M
max_execution_time = 0
```

### Issue: Files not appearing after download
**Solution**: Clear browser cache and refresh (F5)

## Performance Tips

1. **For Large Files**: Configure PHP to use streaming
2. **For Many Files**: Consider archiving old files
3. **For Slow Networks**: Increase timeout in curl options
4. **For Security**: Use behind HTTPS proxy

## Deployment

### Local Development
```bash
php -S localhost:8080
```

### Shared Hosting
1. Upload `index.php` to public_html
2. Create `downloads/` directory
3. Set directory permissions: `chmod 755`
4. Access via: `http://yourdomain.com/transloader/`

### Docker
```dockerfile
FROM php:8.4-apache
RUN docker-php-ext-install curl
COPY index.php /var/www/html/
RUN mkdir -p downloads temp logs && chmod 755 downloads temp logs
```

### Linux Service
```bash
# Create service file
sudo nano /etc/systemd/system/transloader.service

[Unit]
Description=Advanced Transloader Pro
After=network.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/transloader
ExecStart=/usr/bin/php -S 0.0.0.0:8080
Restart=on-failure

[Install]
WantedBy=multi-user.target

# Enable and start
sudo systemctl enable transloader
sudo systemctl start transloader
```

## License

This is a standalone PHP application. Free to use, modify, and distribute.

## Support

For issues or feature requests, review the code in `index.php`. All functions are well-documented and easy to modify.

## Version

**Advanced Transloader Pro v2.0** (Pure PHP)
- Released: January 31, 2026
- Status: Production Ready
- PHP Version: 7.4+ (tested on 8.4.17)

---

**Developed with ❤️ as a pure PHP solution**
No dependencies • No external tools • Just PHP and curl
