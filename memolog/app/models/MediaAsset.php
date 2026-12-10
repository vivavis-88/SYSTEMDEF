<?php

declare(strict_types=1);

/**
 * Model for uploaded photos stored in the media_assets table (BYTEA).
 * All SQL for photos lives here; ImageStore only validates/resizes files.
 */
class MediaAsset extends BaseModel
{
    protected string $table = 'media_assets';
    protected string $primaryKey = 'asset_id';

    public function create(string $mime, string $bytes, int $actorUserId): int
    {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO media_assets (mime_type, byte_size, data, created_by)
                 VALUES (:m, :s, :d, :u) RETURNING asset_id'
            );
            $stmt->bindValue(':m', $mime);
            $stmt->bindValue(':s', strlen($bytes), PDO::PARAM_INT);
            $stmt->bindValue(':d', $bytes, PDO::PARAM_LOB);
            $stmt->bindValue(':u', $actorUserId > 0 ? $actorUserId : null, $actorUserId > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->execute();
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to save the photo.');
        }
    }

    public function isReferenced(string $url): bool
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT 1 FROM establishments WHERE image_url = :u
                 UNION ALL SELECT 1 FROM establishment_products WHERE image_url = :u2 LIMIT 1'
            );
            $stmt->execute([':u' => $url, ':u2' => $url]);
            return $stmt->fetchColumn() !== false;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to check photo usage.');
        }
    }

    public function remove(int $assetId): void
    {
        try {
            $this->db->prepare('DELETE FROM media_assets WHERE asset_id = :id')->execute([':id' => $assetId]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to delete the photo.');
        }
    }

    /** @return array{mime:string,bytes:string}|null */
    public function fetchData(int $assetId): ?array
    {
        try {
            $stmt = $this->db->prepare('SELECT mime_type, byte_size, data FROM media_assets WHERE asset_id = :id');
            $stmt->execute([':id' => $assetId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load the photo.');
        }
        if (!$row) {
            return null;
        }
        $data = $row['data'];
        if (is_resource($data)) {
            $data = stream_get_contents($data);
        }
        return ['mime' => (string) $row['mime_type'], 'bytes' => (string) $data];
    }
}
