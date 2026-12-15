<?php
declare(strict_types=1);

// This file contains the challenge logic, never the flag value.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

function respond(int $code, array $payload): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function normalized_path(string $path): string
{
    $normalized = str_replace('\\', '/', rtrim($path, '/\\'));
    return PHP_OS_FAMILY === 'Windows' ? strtolower($normalized) : $normalized;
}

function private_state_dir(): string
{
    $configured = getenv('DROPZONE_STATE_DIR');
    $directory = $configured !== false && $configured !== ''
        ? $configured
        : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dropzone-' . substr(hash('sha256', dirname(__DIR__)), 0, 16);

    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create private state directory.');
    }

    $resolved = realpath($directory);
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__));
    if ($resolved === false || $documentRoot === false) {
        throw new RuntimeException('Cannot resolve state or document root.');
    }
    $state = normalized_path($resolved);
    $public = normalized_path($documentRoot);
    if ($state === $public || str_starts_with($state . '/', $public . '/')) {
        throw new RuntimeException('DROPZONE_STATE_DIR must be outside the web document root.');
    }
    return $resolved;
}

function hidden_flag(string $directory): string
{
    // Exclusive locking keeps concurrent first-time solves on the same flag.
    $handle = @fopen($directory . DIRECTORY_SEPARATOR . 'flag.secret', 'c+b');
    if ($handle === false) {
        throw new RuntimeException('Cannot open the private flag store.');
    }
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Cannot lock the private flag store.');
        }
        $flag = stream_get_contents($handle);
        if ($flag === false) {
            throw new RuntimeException('Cannot read the private flag store.');
        }
        if ($flag === '') {
            $custom = getenv('DROPZONE_FLAG');
            $flag = $custom !== false && $custom !== '' ? $custom : 'FLAG{' . bin2hex(random_bytes(20)) . '}';
            if (strlen($flag) > 512 || preg_match('/[\x00-\x1F\x7F]/', $flag)) {
                throw new RuntimeException('DROPZONE_FLAG must be a single line of at most 512 bytes.');
            }
            if (fwrite($handle, $flag) !== strlen($flag) || !fflush($handle)) {
                throw new RuntimeException('Cannot persist the generated flag.');
            }
            @chmod($directory . DIRECTORY_SEPARATOR . 'flag.secret', 0600);
        }
        return $flag;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function handle_upload(): never
{
    $file = $_FILES['file'] ?? null;
    if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
        respond(400, ['status' => 'error', 'message' => 'Choose a file to upload. Check the server upload limit if your file is large.']);
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        respond(413, ['status' => 'error', 'message' => 'This file exceeds the server upload limit. Try a smaller file.']);
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_string($file['name']) || !is_uploaded_file($file['tmp_name'])) {
        respond(400, ['status' => 'error', 'message' => 'The upload did not finish. Choose a file and try again.']);
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        respond(413, ['status' => 'error', 'message' => 'The maximum file size is 10 MB.']);
    }

    $filename = basename(str_replace('\\', '/', $file['name']));
    $extension = pathinfo($filename, PATHINFO_EXTENSION);

    // Intentional CTF weakness: this denylist comparison is case-sensitive.
    if ($extension === 'php') {
        respond(422, ['status' => 'blocked', 'message' => 'PHP files are not allowed. The upload filter rejected your file.']);
    }

    $directory = private_state_dir();
    $uploadDirectory = $directory . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadDirectory) && !@mkdir($uploadDirectory, 0700) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Cannot create private upload directory.');
    }
    $id = bin2hex(random_bytes(16));
    // No submitted name or extension is used on disk. Uploads are never executed or served.
    $target = $uploadDirectory . DIRECTORY_SEPARATOR . $id . '.bin';
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Cannot save uploaded file.');
    }
    @chmod($target, 0600);

    if (strcasecmp($extension, 'php') === 0) {
        respond(200, [
            'status' => 'solved',
            'message' => 'You got a PHP file past the filter. Challenge complete.',
            'filename' => $filename,
            'flag' => hidden_flag($directory),
        ]);
    }
    respond(200, [
        'status' => 'accepted',
        'message' => 'File accepted. Now get a PHP file through to unlock the flag.',
        'filename' => $filename,
    ]);
}
