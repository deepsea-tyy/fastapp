<?php

declare(strict_types=1);

namespace App\Common\Service;

use App\Common\AttachmentMediaProbe;
use App\Common\IService;
use App\Common\Upload\FileStorage;
use App\Model\Attachment;
use App\Repository\AttachmentRepository;
use Psr\Http\Message\UploadedFileInterface;

/**
 * @extends IService<Attachment>
 */
final class AttachmentService extends IService
{
    public function __construct(
        protected readonly AttachmentRepository $repository,
        protected readonly FileStorage $storage,
    ) {}

    public function upload(UploadedFileInterface $uploadedFile, int $userId): Attachment
    {
        $fileHash = md5_file($uploadedFile->getRealPath());
        if ($attachment = $this->repository->findByHash($fileHash)) {
            return AttachmentMediaProbe::fillAttachment($attachment, $this->repository);
        }

        return $this->createFromAttachment(
            $this->storage->putUploaded($uploadedFile, $fileHash),
            $userId,
            (string) $uploadedFile->getClientFilename(),
        );
    }

    public function uploadChunk(string $hash, int $chunkIndex, UploadedFileInterface $chunkFile): Attachment|array
    {
        if ($attachment = $this->repository->findByHash($hash)) {
            return AttachmentMediaProbe::fillAttachment($attachment, $this->repository);
        }

        $this->storage->putChunk($hash, $chunkIndex, $chunkFile);

        return ['chunk_index' => $chunkIndex];
    }

    public function mergeChunks(string $hash, string $filename, int $totalChunks, int $userId): Attachment
    {
        if ($attachment = $this->repository->findByHash($hash)) {
            return AttachmentMediaProbe::fillAttachment($attachment, $this->repository);
        }

        return $this->createFromAttachment(
            $this->storage->mergeChunks($hash, $filename, $totalChunks),
            $userId,
            $filename,
        );
    }

    public function attachLocal(
        string $absolutePath,
        int $userId,
        ?string $originName = null,
        ?string $objectName = null,
        bool $move = false,
        string $assetType = null,
        ?int $parentId = null,
        ?int $source = null,
        ?array $infer = null,
    ): Attachment {
        $path = realpath($absolutePath) ?: $absolutePath;
        $hash = md5_file($path) ?: '';
        $parent = $parentId ? $this->findById($parentId) : null;
        $source = $source ?? ($parent ? (int) ($parent->source ?? 0) : 0);
        $inferPayload = $infer ? Attachment::compactInfer($infer) : null;
        $existing = $this->findExistingByHash($hash);
        if ($existing) {
            $this->unlinkStagingIfDifferent($path, $existing);
            $patch = AttachmentMediaProbe::fillMeta([], $existing->absoluteStoragePath());
            if ($assetType && !$existing->asset_type) {
                $patch['asset_type'] = $assetType;
            }
            if ($parentId && !$existing->parent_id) {
                $patch['parent_id'] = $parentId;
            }
            if ($inferPayload) {
                $patch['infer'] = $inferPayload;
            }
            if ($patch) {
                $this->repository->updateById($existing->id, $patch);
                return $this->findById($existing->id);
            }

            return $existing;
        }

        try {
            $stored = $this->storage->putLocal($path, $objectName, $move);

            $row = array_merge($stored->toArray(), [
                'created_by' => $userId,
                'updated_by' => $userId,
                'origin_name' => $originName ?: basename($path),
                'source' => $source,
                'asset_type' => $assetType,
                'parent_id' => $parentId,
            ]);
            $row = AttachmentMediaProbe::fillMeta($row, $stored->absoluteStoragePath());
            if ($inferPayload) {
                $row['infer'] = $inferPayload;
            }

            return $this->repository->create($row);
        } catch (\Throwable $e) {
            $existing = $this->findExistingByHash($hash);
            if ($existing) {
                $this->unlinkStagingIfDifferent($path, $existing);

                return $existing;
            }

            throw $e;
        }
    }

    public function getRepository(): AttachmentRepository
    {
        return $this->repository;
    }

    public function findByHash(string $hash): ?Attachment
    {
        $hash = strtolower(trim($hash));
        if ($hash === '') {
            return null;
        }

        return $this->repository->findByHash($hash);
    }

    public function findByAssetTypeAndObjectName(string $assetType, string $objectName): ?Attachment
    {
        $att = $this->repository->findByObjectName($objectName);
        if (!$att || $att->asset_type != $assetType) {
            return null;
        }

        return $att;
    }

    public function deleteByAssetTypeAndObjectName(string $assetType, string $objectName): int
    {
        $att = $this->findByAssetTypeAndObjectName($assetType, $objectName);
        if (!$att) {
            return 0;
        }

        return $this->deleteById($att->id);
    }

    private function createFromAttachment(Attachment $file, int $userId, string $originName): Attachment
    {
        $row = array_merge($file->toArray(), [
            'created_by' => $userId,
            'origin_name' => $originName,
            'source' => 1,
        ]);
        $row = AttachmentMediaProbe::fillMeta($row, $file->absoluteStoragePath());

        return $this->repository->create($row);
    }

    public function replaceInPlace(Attachment $att, string $absolutePath, int $userId, bool $move = false, string $assetType = null, ?int $source = null): Attachment
    {
        $srcPath = realpath($absolutePath) ?: $absolutePath;
        $oldPath = $att->absoluteStoragePath();
        $srcSuffix = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION) ?: '');
        $oldSuffix = strtolower(pathinfo($oldPath, PATHINFO_EXTENSION) ?: $att->suffix ?: '');

        $target = $oldPath;
        $objectName = $att->object_name;
        $url = $att->url;
        if ($srcSuffix && $srcSuffix != $oldSuffix) {
            $target = preg_replace('/\.[^.]+$/', '.' . $srcSuffix, $oldPath) ?: ($oldPath . '.' . $srcSuffix);
            $objectName = preg_replace('/\.[^.]+$/', '.' . $srcSuffix, $objectName ?: basename($oldPath));
            $url = preg_replace('/\.[^.]+$/', '.' . $srcSuffix, $url ?: '');
        }

        $targetDir = dirname($target);
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        if ($srcPath != $target) {
            $ok = $move ? rename($srcPath, $target) : copy($srcPath, $target);
            if (!$ok) {
                throw new \RuntimeException('ATTACHMENT_REPLACE_FAILED');
            }
            if (!$move && is_file($srcPath)) {
                @unlink($srcPath);
            }
        }
        if ($oldPath != $target && is_file($oldPath)) {
            @unlink($oldPath);
        }

        $suffix = pathinfo($target, PATHINFO_EXTENSION) ?: $att->suffix;
        $mimeType = mime_content_type($target) ?: $att->mime_type;
        $update = [
            'hash' => md5_file($target) ?: $att->hash,
            'object_name' => $objectName ?: $att->object_name,
            'url' => $url ?: $att->url,
            'suffix' => $suffix,
            'mime_type' => $mimeType,
            'image_wh' => null,
            'duration_ms' => 0,
            'updated_by' => $userId,
        ];
        $update = AttachmentMediaProbe::fillMeta($update, $target);
        if ($assetType) {
            $update['asset_type'] = $assetType;
        }
        if ($source !== null) {
            $update['source'] = $source;
        }
        $this->repository->updateById($att->id, $update);

        return $this->findById($att->id);
    }

    private function findExistingByHash(string $hash): ?Attachment
    {
        if (!$hash) {
            return null;
        }
        $existing = $this->repository->findByHash($hash);
        if (!$existing) {
            return null;
        }
        if (!is_file($existing->absoluteStoragePath())) {
            return null;
        }

        return $existing;
    }

    private function unlinkStagingIfDifferent(string $stagingPath, Attachment $existing): void
    {
        $storedPath = $existing->absoluteStoragePath();
        $normStaging = str_replace('\\', '/', realpath($stagingPath) ?: $stagingPath);
        $normStored = str_replace('\\', '/', realpath($storedPath) ?: $storedPath);
        if ($normStaging != $normStored) {
            @unlink($stagingPath);
        }
    }
}
