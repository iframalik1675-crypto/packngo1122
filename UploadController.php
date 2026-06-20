<?php
/**
 * PackNGo — Upload Controller
 * POST /api/admin/upload — Admin only, handles gallery image uploads.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/Database.php';
require_once dirname(__DIR__) . '/Models/BaseModel.php';
require_once dirname(__DIR__) . '/Models/GalleryModel.php';
require_once dirname(__DIR__, 2) . '/helpers/Sanitizer.php';
require_once dirname(__DIR__, 2) . '/helpers/Response.php';
require_once dirname(__DIR__, 2) . '/middleware/AdminAuthMiddleware.php';

class UploadController
{
    private GalleryModel $gallery;

    public function __construct()
    {
        AdminAuthMiddleware::require();
        $this->gallery = new GalleryModel();
    }

    public function image(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';

        if (empty($_FILES['image'])) {
            Response::json(['success' => false, 'message' => 'No file uploaded.'], 400);
            return;
        }

        $file     = $_FILES['image'];
        $maxSize  = $config['upload']['max_size'];
        $allowed  = $config['upload']['allowed_types'];
        $uploadDir= $config['upload']['path'] . 'gallery/';

        // Validate
        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => 'Upload error code: ' . $file['error']], 400);
            return;
        }
        if ($file['size'] > $maxSize) {
            Response::json(['success' => false, 'message' => 'File too large. Max ' . ($maxSize / 1024 / 1024) . ' MB.'], 413);
            return;
        }

        // Verify MIME (do not trust file extension alone)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        $mimeAllowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mime, $mimeAllowed, true)) {
            Response::json(['success' => false, 'message' => 'Invalid file type. Allowed: JPG, PNG, WEBP.'], 415);
            return;
        }

        // Generate safe filename
        $ext      = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            default      => 'jpg',
        };
        $filename = bin2hex(random_bytes(12)) . '.' . $ext;
        $destPath = $uploadDir . $filename;

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            Response::json(['success' => false, 'message' => 'Failed to save file.'], 500);
            return;
        }

        // Save to DB
        $title   = Sanitizer::string($_POST['title']    ?? '', 150);
        $alt     = Sanitizer::string($_POST['alt_text'] ?? $title, 200);
        $cat     = Sanitizer::string($_POST['category'] ?? '', 60);
        $destId  = !empty($_POST['destination_id']) ? (int)$_POST['destination_id'] : null;
        $active  = isset($_POST['is_active']) ? (int)(bool)$_POST['is_active'] : 1;
        $order   = isset($_POST['sort_order']) ? (int)$_POST['sort_order'] : 0;

        $id = $this->gallery->insert([
            'destination_id' => $destId,
            'title'          => $title,
            'file_name'      => $filename,
            'file_path'      => 'public/uploads/gallery/' . $filename,
            'alt_text'       => $alt,
            'category'       => $cat,
            'is_active'      => $active,
            'sort_order'     => $order,
        ]);

        Response::json([
            'success'   => true,
            'id'        => $id,
            'file_name' => $filename,
            'file_path' => 'public/uploads/gallery/' . $filename,
            'message'   => 'Image uploaded successfully.',
        ], 201);
    }

    /** GET /api/admin/gallery */
    public function listAll(): void
    {
        // Fetch all images (both active and inactive) ordered by sort_order
        $db = Database::getInstance();
        $images = $db->fetchAll(
            "SELECT g.*, d.name AS destination_name
               FROM gallery_images g
          LEFT JOIN destinations d ON d.id = g.destination_id
           ORDER BY g.sort_order ASC, g.id DESC"
        );
        Response::json(['success' => true, 'data' => $images]);
    }

    /** PUT /api/admin/gallery/:id */
    public function updateImage(int $id): void
    {
        $img = $this->gallery->findById($id);
        if (!$img) {
            Response::notFound('Image not found.');
            return;
        }

        $raw = (array) json_decode(file_get_contents('php://input'), true);

        $title   = isset($raw['title']) ? Sanitizer::string($raw['title'], 150) : $img['title'];
        $alt     = isset($raw['alt_text']) ? Sanitizer::string($raw['alt_text'], 200) : $img['alt_text'];
        $cat     = isset($raw['category']) ? Sanitizer::string($raw['category'], 60) : $img['category'];

        $destId  = $img['destination_id'];
        if (array_key_exists('destination_id', $raw)) {
            $destId = !empty($raw['destination_id']) ? (int)$raw['destination_id'] : null;
        }

        $active  = isset($raw['is_active']) ? (int)(bool)$raw['is_active'] : (int)$img['is_active'];
        $order   = isset($raw['sort_order']) ? (int)$raw['sort_order'] : (int)$img['sort_order'];

        $ok = $this->gallery->update($id, [
            'destination_id' => $destId,
            'title'          => $title,
            'alt_text'       => $alt,
            'category'       => $cat,
            'is_active'      => $active,
            'sort_order'     => $order,
        ]) >= 0;

        Response::json(['success' => $ok, 'message' => $ok ? 'Image updated.' : 'Failed to update.']);
    }

    /** DELETE /api/admin/gallery/:id */
    public function deleteImage(int $id): void
    {
        $img = $this->gallery->findById($id);
        if (!$img) {
            Response::notFound('Image not found.');
        }
        // Remove file
        $full = dirname(__DIR__, 2) . '/' . $img['file_path'];
        if (file_exists($full)) {
            @unlink($full);
        }
        $ok = $this->gallery->delete($id) > 0;
        Response::json(['success' => $ok, 'message' => $ok ? 'Image deleted.' : 'Delete failed.']);
    }
}
