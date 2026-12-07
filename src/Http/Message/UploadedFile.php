<?php

declare(strict_types=1);

namespace Turnout\Http\Message;

use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;

/** A PSR-7 file uploaded: its stream (or the temporary file PHP wrote), what the client said of it. */
final class UploadedFile implements UploadedFileInterface
{
    private bool $moved = false;

    public function __construct(
        private StreamInterface|string $file,
        private readonly ?int $size = null,
        private readonly int $error = UPLOAD_ERR_OK,
        private readonly ?string $clientFilename = null,
        private readonly ?string $clientMediaType = null,
    ) {
        if ($error < UPLOAD_ERR_OK || $error > UPLOAD_ERR_EXTENSION) {
            throw new \InvalidArgumentException("An upload error is one of PHP's UPLOAD_ERR_* constants, $error given");
        }
    }

    public function getStream(): StreamInterface
    {
        $this->available();
        if ($this->file instanceof StreamInterface) {
            return $this->file;
        }
        $resource = fopen($this->file, 'r');
        if ($resource === false) {
            throw new \RuntimeException("The uploaded file {$this->file} could not be opened");
        }

        return $this->file = new Stream($resource);
    }

    public function moveTo(string $targetPath): void
    {
        $this->available();
        if ($targetPath === '') {
            throw new \InvalidArgumentException('A file is moved to a path');
        }
        if (is_string($this->file)) {
            // a file PHP received: moved only if it is one (not any path given)
            $moved = PHP_SAPI === 'cli' ? rename($this->file, $targetPath) : move_uploaded_file($this->file, $targetPath);
            if (!$moved) {
                throw new \RuntimeException("The uploaded file could not be moved to $targetPath");
            }
        } else {
            $target = fopen($targetPath, 'w');
            if ($target === false) {
                throw new \RuntimeException("The uploaded file could not be moved to $targetPath");
            }
            if ($this->file->isSeekable()) {
                $this->file->rewind();
            }
            while (!$this->file->eof()) {
                fwrite($target, $this->file->read(8192));
            }
            fclose($target);
            $this->file->close();
        }
        $this->moved = true;
    }

    public function getSize(): ?int
    {
        return $this->size;
    }

    public function getError(): int
    {
        return $this->error;
    }

    public function getClientFilename(): ?string
    {
        return $this->clientFilename;
    }

    public function getClientMediaType(): ?string
    {
        return $this->clientMediaType;
    }

    private function available(): void
    {
        if ($this->error !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('The file was not uploaded (error ' . $this->error . ')');
        }
        if ($this->moved) {
            throw new \RuntimeException('The uploaded file has been moved');
        }
    }
}
