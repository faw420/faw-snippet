<?php
if (! defined('ABSPATH')) {
    exit;
}

/**
 * Resolves and manages snippet source files.
 *
 * Snippet metadata is retrieved through Faw_Snippet_Repository. This class
 * owns all filesystem operations for PHP, CSS, JavaScript, and embedded PHP.
 */
class Faw_File_Manager
{
    const SNIPPET_DIRECTORY = 'includes/faw-snippet/';
    const MAX_SOURCE_BYTES = 2097152; // 2 MiB.


    /**
     * Get the absolute path for a snippet source file.
     *
     * EMBED_PHP intentionally uses the PHP extension.
     */
    public static function give_snippet_file_path(string $slug, int $type): string
    {
        $extension = Faw_Snippet_Types::get_type_string($type, true);

        if (
            $slug === '' ||
            sanitize_title($slug) !== $slug ||
            ! in_array($extension, ['js', 'css', 'php'], true)
        ) {
            return '';
        }

        return trailingslashit(FAW_SNIPPET_PATH)
            . self::SNIPPET_DIRECTORY
            . $slug
            . '.'
            . $extension;
    }


    /**
     * Get the URL for a snippet source file.
     */
    public static function give_snippet_file_url(string $slug, int $type): string
    {
        $extension = Faw_Snippet_Types::get_type_string($type, true);

        if (
            $slug === '' ||
            sanitize_title($slug) !== $slug ||
            ! in_array($extension, ['js', 'css', 'php'], true)
        ) {
            return '';
        }

        return trailingslashit(FAW_SNIPPET_URL)
            . self::SNIPPET_DIRECTORY
            . $slug
            . '.'
            . $extension;
    }


    /**
     * Read a snippet's source code.
     *
     * @return string|WP_Error Source code, or an error if the file is unavailable.
     */
    public static function read_snippet_source(string $slug, int $type): string|WP_Error
    {
        $file_path = self::give_snippet_file_path($slug, $type);

        if ($file_path === '') {
            return new WP_Error(
                'faw_invalid_snippet_file_path',
                'The snippet source file path is invalid.',
                ['status' => 400]
            );
        }

        if (! is_file($file_path) || ! is_readable($file_path)) {
            return new WP_Error(
                'faw_snippet_source_not_found',
                'The snippet source file does not exist or is not readable.',
                ['status' => 404]
            );
        }

        $source = file_get_contents($file_path);

        if ($source === false) {
            return new WP_Error(
                'faw_snippet_source_read_failed',
                'Could not read the snippet source file.',
                ['status' => 500]
            );
        }

        return $source;
    }


    /**
     * Create or replace a snippet source file.
     *
     * This method is filesystem-only. The caller supplies the trusted slug and
     * type retrieved from the snippet repository; no database query is made here.
     * If the target file exists, it is safely replaced. If it does not exist,
     * it is created.
     *
     * @return true|WP_Error True when the source has been saved.
     */
    public static function write_snippet_source(
        string $slug,
        int $type,
        string $source
    ): true|WP_Error {
        $extension = Faw_Snippet_Types::get_type_string($type, true);

        if (
            $slug === '' ||
            sanitize_title($slug) !== $slug ||
            ! in_array($extension, ['js', 'css', 'php'], true)
        ) {
            return new WP_Error(
                'faw_invalid_snippet_file',
                'The snippet slug or file type is invalid.',
                ['status' => 400]
            );
        }

        if (
            strlen($source) > self::MAX_SOURCE_BYTES ||
            strpos($source, "\0") !== false ||
            preg_match('//u', $source) !== 1
        ) {
            return new WP_Error(
                'faw_invalid_snippet_source',
                'Source code must be valid UTF-8 text, contain no null bytes, and not exceed 2 MiB.',
                ['status' => 400]
            );
        }

        $file_path = self::give_snippet_file_path($slug, $type);

        if ($file_path === '') {
            return new WP_Error(
                'faw_invalid_snippet_file_path',
                'Could not determine the snippet source file path.',
                ['status' => 400]
            );
        }

        return self::write_source_to_file($file_path, $source, $type);
    }


    /**
     * Write source to a temporary file, then replace the target file.
     *
     * The temporary file is created in the target directory so the final
     * rename stays on the same filesystem. On platforms where rename cannot
     * overwrite an existing file, the old file is temporarily backed up and
     * restored if the replacement fails.
     *
     * @return true|WP_Error
     */
    private static function write_source_to_file(
        string $file_path,
        string $source,
        int $type
    ): true|WP_Error {
        $directory = self::get_real_snippet_directory();

        if (is_wp_error($directory)) {
            return $directory;
        }

        $file_path = wp_normalize_path($file_path);
        $real_directory = wp_normalize_path($directory);
        $file_name = basename($file_path);

        // Rebase the generated filename onto the canonical directory path.
        // This also handles installations where the plugin path uses a symlink.
        if ($file_name === '' || $file_name === '.' || $file_name === '..') {
            return new WP_Error(
                'faw_invalid_snippet_file_path',
                'The snippet source file name is invalid.',
                ['status' => 400]
            );
        }

        $file_path = trailingslashit($real_directory) . $file_name;

        if (is_link($file_path) || (file_exists($file_path) && ! is_file($file_path))) {
            return new WP_Error(
                'faw_unsafe_snippet_file',
                'The snippet destination is not a regular file.',
                ['status' => 400]
            );
        }

        if (! is_writable($directory)) {
            return new WP_Error(
                'faw_snippet_directory_not_writable',
                'The snippet directory is not writable.',
                ['status' => 500]
            );
        }

        clearstatcache(true, $file_path);

        $existing_permissions = 0644;

        if (is_file($file_path)) {
            $file_permissions = fileperms($file_path);

            if ($file_permissions !== false) {
                $existing_permissions = $file_permissions & 0777;
            }
        }

        // tempnam creates a unique temporary file in the same directory.
        $temporary_path = tempnam($directory, '.faw-snippet-');

        if ($temporary_path === false) {
            return new WP_Error(
                'faw_snippet_temp_file_failed',
                'Could not create a temporary snippet file.',
                ['status' => 500]
            );
        }

        $temporary_directory = realpath(dirname($temporary_path));
        $expected_directory = realpath($directory);

        if (
            $temporary_directory === false ||
            $expected_directory === false ||
            wp_normalize_path($temporary_directory) !== wp_normalize_path($expected_directory)
        ) {
            @unlink($temporary_path);

            return new WP_Error(
                'faw_snippet_temp_file_location_invalid',
                'The temporary file was not created in the snippet directory.',
                ['status' => 500]
            );
        }

        $handle = @fopen($temporary_path, 'wb');

        if ($handle === false) {
            @unlink($temporary_path);

            return new WP_Error(
                'faw_snippet_temp_file_open_failed',
                'Could not open the temporary snippet file for writing.',
                ['status' => 500]
            );
        }

        $source_length = strlen($source);
        $written_bytes = 0;
        $write_failed = false;

        // fwrite can write fewer bytes than requested, so continue until complete.
        while ($written_bytes < $source_length) {
            $written = fwrite($handle, substr($source, $written_bytes));

            if ($written === false || $written === 0) {
                $write_failed = true;
                break;
            }

            $written_bytes += $written;
        }

        if (! fflush($handle)) {
            $write_failed = true;
        }

        if (function_exists('fsync') && ! fsync($handle)) {
            $write_failed = true;
        }

        fclose($handle);

        if ($write_failed || $written_bytes !== $source_length) {
            @unlink($temporary_path);

            return new WP_Error(
                'faw_snippet_source_write_failed',
                'Could not write the complete snippet source to the temporary file.',
                ['status' => 500]
            );
        }

        @chmod($temporary_path, $existing_permissions);

        // Confirm the bytes on disk match the submitted source before replacement.
        clearstatcache(true, $temporary_path);
        $temporary_size = filesize($temporary_path);

        if ($temporary_size === false || $temporary_size !== $source_length) {
            @unlink($temporary_path);

            return new WP_Error(
                'faw_snippet_source_verification_failed',
                'The temporary snippet file did not pass the size verification.',
                ['status' => 500]
            );
        }

        $replacement = self::replace_file($temporary_path, $file_path);

        if (is_wp_error($replacement)) {
            @unlink($temporary_path);
            return $replacement;
        }

        clearstatcache(true, $file_path);

        // PHP OPcache may otherwise continue executing the previous version.
        if (
            Faw_Snippet_Types::get_type_string($type, true) === 'php' &&
            function_exists('opcache_invalidate')
        ) {
            @opcache_invalidate($file_path, true);
        }

        return true;
    }


    /**
     * Replace the destination with the completed temporary file.
     *
     * @return true|WP_Error
     */
    private static function replace_file(
        string $temporary_path,
        string $file_path
    ): true|WP_Error {
        // On POSIX, rename over an existing file is atomic.
        if (DIRECTORY_SEPARATOR !== '\\' || ! file_exists($file_path)) {
            if (! @rename($temporary_path, $file_path)) {
                return new WP_Error(
                    'faw_snippet_file_replace_failed',
                    'Could not move the completed source file into place.',
                    ['status' => 500]
                );
            }

            return true;
        }

        // Windows generally cannot rename over an existing destination.
        $backup_path = dirname($file_path)
            . DIRECTORY_SEPARATOR
            . '.' . basename($file_path)
            . '.backup-' . wp_generate_uuid4();

        if (! @rename($file_path, $backup_path)) {
            return new WP_Error(
                'faw_snippet_file_backup_failed',
                'Could not safely preserve the existing snippet file.',
                ['status' => 500]
            );
        }

        if (! @rename($temporary_path, $file_path)) {
            // Restore the old source if the new file could not be installed.
            if (! @rename($backup_path, $file_path)) {
                error_log(
                    '[FAW Snippet] Failed to restore source backup for file: '
                        . basename($file_path)
                );

                return new WP_Error(
                    'faw_snippet_file_restore_failed',
                    'The new source could not be installed and the previous source could not be restored. Check the snippet directory immediately.',
                    ['status' => 500]
                );
            }

            return new WP_Error(
                'faw_snippet_file_replace_failed',
                'Could not install the new snippet source. The previous file was restored.',
                ['status' => 500]
            );
        }

        if (is_file($backup_path) && ! @unlink($backup_path)) {
            error_log(
                '[FAW Snippet] Could not remove a temporary source backup for: '
                    . basename($file_path)
            );
        }

        return true;
    }


    /**
     * Ensure the snippet directory exists and resolves inside the plugin folder.
     *
     * @return string|WP_Error Canonical absolute directory path.
     */
    private static function get_real_snippet_directory(): string|WP_Error
    {
        $plugin_root = realpath(FAW_SNIPPET_PATH);

        if ($plugin_root === false) {
            return new WP_Error(
                'faw_plugin_directory_unavailable',
                'Could not resolve the plugin directory.',
                ['status' => 500]
            );
        }

        $snippet_directory = trailingslashit(FAW_SNIPPET_PATH) . self::SNIPPET_DIRECTORY;

        if (! is_dir($snippet_directory) && ! wp_mkdir_p($snippet_directory)) {
            return new WP_Error(
                'faw_snippet_directory_create_failed',
                'Could not create the snippet source directory.',
                ['status' => 500]
            );
        }

        $real_directory = realpath($snippet_directory);

        if ($real_directory === false) {
            return new WP_Error(
                'faw_snippet_directory_unavailable',
                'Could not resolve the snippet source directory.',
                ['status' => 500]
            );
        }

        $normalized_root = trailingslashit(wp_normalize_path($plugin_root));
        $normalized_directory = trailingslashit(wp_normalize_path($real_directory));

        // Reject symlinked snippet directories that point outside this plugin.
        if (strpos($normalized_directory, $normalized_root) !== 0) {
            return new WP_Error(
                'faw_snippet_directory_outside_plugin',
                'The snippet source directory must remain inside the plugin directory.',
                ['status' => 500]
            );
        }

        return $real_directory;
    }


    /**
     * Check whether a snippet source file exists.
     */
    public static function validate_file_path(string $slug, int $type): bool
    {
        $file_path = self::give_snippet_file_path($slug, $type);

        return $file_path !== '' && is_file($file_path) && ! is_link($file_path);
    }
}
