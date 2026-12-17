<?php
/**
 * FastApp.
 * 文件访问控制器
 * @Author deepsea
 * @Contact (telegram:deepsea159)
 */

namespace App\Http\Api\Controller;

use App\Common\AbstractController;
use App\Common\Result;
use App\Common\Tools;
use App\Common\Service\AttachmentService;
use App\Http\CurrentUser;
use App\Http\PlatformClient;
use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\GetMapping;
use Hyperf\HttpServer\Annotation\PostMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Hyperf\HttpMessage\Stream\SwooleFileStream;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;

#[Controller]
class FileController extends AbstractController
{
    private const PKG_SCHEMA_VERSIONS = [1];

    private const PKG_PLATFORMS = ['macArm', 'macIntel', 'win'];

    /** 分平台组件 */
    private const PKG_PLATFORM_COMPONENTS = ['cmd', 'fastapp'];

    /** 通用组件 */
    private const PKG_COMMON_COMPONENTS = ['ui', 'storage', 'tools'];

    /** 模型包 lane：storage/pkg/models/{runtime}/ */
    private const MODEL_PKG_RUNTIMES = ['mlx', 'cuda', 'common'];

    /** Range 单段上限，避免 fread 无界撑爆 worker */
    private const MAX_RANGE_BYTES = 8 * 1024 * 1024;

    public function __construct(
        protected readonly HttpResponse $response,
        protected readonly AttachmentService $attachmentService,
        private readonly PlatformClient $platformClient,
        private readonly CurrentUser $currentUser,
    ) {}

    #[GetMapping(path: '/api/file')]
    public function getFile(): ResponseInterface
    {
        $request = Tools::getContainer()->get(RequestInterface::class);
        $id = (int) $request->query('id', 0);
        $path = $request->query('path', '');
        if ($id) {
            $attachment = $this->attachmentService->findById($id);
            if (!$attachment) {
                return $this->response->withStatus(404);
            }
            $path = $attachment->url;
        }
        $filePath = Tools::storage_path($path);
        if (!file_exists($filePath)) {
            return $this->response->withStatus(404);
        }

        $mimeType = $this->getMimeType($filePath);
        $filename = basename($filePath);

        if ($this->isTextFile($filePath)) {
            $fileContent = $this->convertToUtf8(file_get_contents($filePath));
            return $this->response->withHeader('Content-Type', $mimeType)
                ->withHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
                ->withHeader('Content-Length', (string) strlen($fileContent))
                ->withBody(new SwooleStream($fileContent));
        }

        return $this->streamBinary($filePath, $mimeType, $filename, $request);
    }

    /** 桌面壳运行时清单：storage/pkg/v{N}/{platform}/manifest.json */
    #[GetMapping(path: '/api/file/manifest')]
    public function getManifest(): ResponseInterface
    {
        $request = Tools::getContainer()->get(RequestInterface::class);
        $platform = (string) $request->query('platform', '');
        $v = (int) $request->query('v', 1);

        if (!$this->isValidPkgSchema($v) || !$this->isValidPkgPlatform($platform)) {
            return $this->response->withStatus(400);
        }

        $filePath = Tools::storage_path("pkg/v{$v}/{$platform}/manifest.json");
        if (!is_file($filePath)) {
            return $this->response->withStatus(404);
        }

        $content = file_get_contents($filePath);
        if (!is_string($content)) {
            return $this->response->withStatus(500);
        }

        return $this->response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Content-Disposition', 'inline; filename="manifest.json"')
            ->withHeader('Content-Length', (string) strlen($content))
            ->withBody(new SwooleStream($content));
    }

    /** 桌面壳组件包：platform → cmd/fastapp；common → ui/storage/tools */
    #[GetMapping(path: '/api/file/pkg')]
    public function getPkg(): ResponseInterface
    {
        $request = Tools::getContainer()->get(RequestInterface::class);
        $platform = (string) $request->query('platform', '');
        $component = (string) $request->query('component', '');
        $v = (int) $request->query('v', 1);

        if (!$this->isValidPkgSchema($v) || !$this->isValidPkgComponent($component)) {
            return $this->response->withStatus(400);
        }

        if ($this->isPlatformComponent($component)) {
            if (!$this->isValidPkgPlatform($platform)) {
                return $this->response->withStatus(400);
            }
            $rel = "pkg/v{$v}/{$platform}/{$component}.7z";
        } else {
            $rel = "pkg/v{$v}/common/{$component}.7z";
        }

        $filePath = Tools::storage_path($rel);
        if (!is_file($filePath)) {
            return $this->response->withStatus(404);
        }

        return $this->streamBinary(
            $filePath,
            'application/x-7z-compressed',
            basename($filePath),
            $request,
        );
    }

    /** 模型权重包：storage/pkg/models/{runtime}/{key}/{artifact}.7z */
    #[GetMapping(path: '/api/file/model')]
    public function getModel(): ResponseInterface
    {
        $request = Tools::getContainer()->get(RequestInterface::class);
        $runtime = (string) $request->query('runtime', '');
        $key = (string) $request->query('key', '');
        $artifact = (string) $request->query('artifact', '');

        if (!$this->isValidModelPkgRuntime($runtime)
            || !$this->isValidModelPkgToken($key)
            || !$this->isValidModelPkgToken($artifact)
        ) {
            return $this->response->withStatus(400);
        }

        $filePath = Tools::storage_path("pkg/models/{$runtime}/{$key}/{$artifact}.7z");
        if (!is_file($filePath)) {
            return $this->response->withStatus(404);
        }

        return $this->streamBinary(
            $filePath,
            'application/x-7z-compressed',
            basename($filePath),
            $request,
        );
    }

    /**
     * 公共签名图片上传：桌面读本地附件封包转发；平台解包落附件，只返回平台附件，不处理业务数据。
     */
    #[PostMapping(path: '/api/file/image/upload')]
    public function uploadImage(): Result
    {
        $request = Tools::getContainer()->get(RequestInterface::class);
        if (Tools::is_desktop_runtime()) {
            $att = $this->attachmentService->findById((int) $request->input('attachment_id', 0));
            if (!$att) {
                return $this->error('图片不存在');
            }

            return $this->success($this->platformClient->uploadImage($att));
        }

        $envelope = json_decode((string) $request->post('envelope', ''), true) ?: [];
        try {
            [$payload, $userId] = $this->platformClient->open($envelope);
        } catch (\Throwable) {
            $userId = $this->currentUser->id();
        }
        $file = $request->file('file');
        if (!$file) {
            return $this->error('图片内容无效');
        }
        $att = $this->attachmentService->upload($file, $userId);

        return $this->success(['id' => $att->id, 'url' => $att->url]);
    }

    private function isValidPkgSchema(int $v): bool
    {
        return in_array($v, self::PKG_SCHEMA_VERSIONS, true);
    }

    private function isValidModelPkgRuntime(string $runtime): bool
    {
        return $runtime && in_array($runtime, self::MODEL_PKG_RUNTIMES, true);
    }

    private function isValidModelPkgToken(string $token): bool
    {
        return $token && (bool) preg_match('/^[A-Za-z0-9._-]+$/', $token);
    }

    private function isValidPkgPlatform(string $platform): bool
    {
        return $platform && in_array($platform, self::PKG_PLATFORMS, true);
    }

    private function isValidPkgComponent(string $component): bool
    {
        return $this->isPlatformComponent($component) || $this->isCommonComponent($component);
    }

    private function isPlatformComponent(string $component): bool
    {
        return in_array($component, self::PKG_PLATFORM_COMPONENTS, true);
    }

    private function isCommonComponent(string $component): bool
    {
        return in_array($component, self::PKG_COMMON_COMPONENTS, true);
    }

    private function streamBinary(string $filePath, string $mimeType, string $filename, RequestInterface $request): ResponseInterface
    {
        $fileSize = (int) filesize($filePath);
        $range = $request->getHeaderLine('Range');

        if ($range && preg_match('/bytes=(\d+)-(\d*)/', $range, $matches)) {
            $start = (int) $matches[1];
            $end = $matches[2] !== '' ? (int) $matches[2] : $fileSize - 1;
            $end = min($end, $fileSize - 1, $start + self::MAX_RANGE_BYTES - 1);

            if ($start > $end || $start >= $fileSize) {
                return $this->response->withStatus(416)
                    ->withHeader('Content-Range', 'bytes */' . $fileSize);
            }

            $length = $end - $start + 1;
            $handle = fopen($filePath, 'rb');
            fseek($handle, $start);
            $content = fread($handle, $length);
            fclose($handle);

            return $this->response->withStatus(206)
                ->withHeader('Content-Type', $mimeType)
                ->withHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
                ->withHeader('Accept-Ranges', 'bytes')
                ->withHeader('Content-Range', 'bytes ' . $start . '-' . $end . '/' . $fileSize)
                ->withHeader('Content-Length', (string) $length)
                ->withBody(new SwooleStream($content ?: ''));
        }

        // 全量：Swoole sendfile，不把文件读进 PHP 堆
        return $this->response->withHeader('Content-Type', $mimeType)
            ->withHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->withHeader('Accept-Ranges', 'bytes')
            ->withHeader('Content-Length', (string) $fileSize)
            ->withBody(new SwooleFileStream($filePath));
    }

    private function getMimeType(string $filePath): string
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'zip' => 'application/zip',
            '7z' => 'application/x-7z-compressed',
            'rar' => 'application/x-rar-compressed',
            'mp4' => 'video/mp4',
            'avi' => 'video/x-msvideo',
            'mov' => 'video/quicktime',
            'wmv' => 'video/x-ms-wmv',
            'flv' => 'video/x-flv',
            'mkv' => 'video/x-matroska',
            'webm' => 'video/webm',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'ogg' => 'audio/ogg',
            'aac' => 'audio/aac',
            'm4a' => 'audio/mp4',
            'flac' => 'audio/flac',
            'wma' => 'audio/x-ms-wma',
            'ape' => 'audio/ape',
            'json' => 'application/json; charset=utf-8',
            'xml' => 'application/xml; charset=utf-8',
            'txt' => 'text/plain; charset=utf-8',
            'html' => 'text/html; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
        ];

        return $mimeTypes[$extension] ?? 'application/octet-stream';
    }

    private function isTextFile(string $filePath): bool
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        $textExtensions = ['txt', 'html', 'htm', 'css', 'js', 'json', 'xml', 'csv', 'md', 'log', 'ini', 'conf', 'config', 'php'];

        return in_array($extension, $textExtensions);
    }

    private function convertToUtf8(string $content): string
    {
        $detectedEncoding = mb_detect_encoding($content, ['UTF-8', 'GBK', 'GB2312', 'ISO-8859-1', 'ASCII'], true);

        if ($detectedEncoding === 'UTF-8' || $detectedEncoding === false) {
            if (mb_check_encoding($content, 'UTF-8')) {
                return $content;
            }
            $detectedEncoding = 'GBK';
        }

        if ($detectedEncoding && $detectedEncoding !== 'UTF-8') {
            $content = mb_convert_encoding($content, 'UTF-8', $detectedEncoding);
        }

        return $content;
    }
}
