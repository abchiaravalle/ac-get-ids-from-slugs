<?php
/**
 * Plugin Name: ACW URL to Post IDs
 * Description: Paste URLs or slugs and get matching post IDs in a table. Adds one-click copy for each column in Sheets-friendly format, plus full CSV export.
 * Version: 1.1.0
 * Author: ACWebDev
 */

if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
    add_management_page(
        'URL to Post IDs',
        'URL to Post IDs',
        'manage_options',
        'acw-url-to-postids',
        'acw_url_to_postids_page'
    );
});

function acw_url_to_postids_page() {
    if (!current_user_can('manage_options')) return;

    $results = [];
    $input   = isset($_POST['acw_lines']) ? wp_unslash($_POST['acw_lines']) : '';
    $nonce_ok = isset($_POST['_wpnonce']) && wp_verify_nonce(sanitize_text_field($_POST['_wpnonce']), 'acw_url_to_postids');

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $nonce_ok) {
        $lines = preg_split('/\r\n|\r|\n/', $input);
        foreach ($lines as $raw) {
            $line = trim($raw);
            if ($line === '') continue;

            $parsed = acw_parse_line($line);
            $lookup = acw_lookup_post($parsed);

            $results[] = array_merge($parsed, $lookup, [
                'input' => $line,
            ]);
        }
    }

    ?>
    <div class="wrap">
        <h1>URL to Post IDs</h1>
        <p>Paste one item per line. Accepted formats: full URL, plain slug, nested path like <code>parent/child</code>, or CSV like <code>my-slug, https://example.com/blog/my-slug/</code>.</p>

        <form method="post" action="">
            <?php wp_nonce_field('acw_url_to_postids'); ?>
            <textarea name="acw_lines" rows="10" style="width:100%; max-width:100%; font-family: Menlo, Consolas, monospace; font-size:13px;"><?php echo esc_textarea($input); ?></textarea>
            <p>
                <button type="submit" class="button button-primary">Get Post IDs</button>
            </p>
        </form>

        <?php if (!empty($results)): ?>
            <?php
            // Prepare row data for the table and for the copy helpers
            $csv_rows = [];
            $col_input = [];
            $col_slug = [];
            $col_type = [];
            $col_id = [];
            $col_title = [];
            $col_status = [];
            $col_permalink = [];

            foreach ($results as $row) {
                $post_id   = $row['post_id'];
                $ptype     = $row['post_type'] ?: '';
                $title     = $post_id ? get_the_title($post_id) : '';
                $status    = $post_id ? get_post_status($post_id) : '';
                $edit_link = $post_id ? get_edit_post_link($post_id, '') : '';
                $view_link = $post_id ? get_permalink($post_id) : '';

                $csv_rows[] = [
                    $row['input'],
                    $row['path_or_slug'],
                    $ptype,
                    $post_id ?: '',
                    $title,
                    $status,
                    $view_link,
                ];

                $col_input[]     = $row['input'];
                $col_slug[]      = $row['path_or_slug'];
                $col_type[]      = $ptype;
                $col_id[]        = $post_id ? (string)$post_id : '';
                $col_title[]     = $title;
                $col_status[]    = $status;
                $col_permalink[] = $view_link;
            }
            ?>

            <div class="card" style="padding:12px; margin-top:16px;">
                <h2 style="margin-top:0;">Quick Copy</h2>
                <p style="margin-bottom:8px;">Each button copies a single column as a newline list that pastes cleanly into a Sheets column.</p>
                <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                    <button type="button" class="button" onclick="acwCopyColumn('acwColInput')">Copy Input</button>
                    <button type="button" class="button" onclick="acwCopyColumn('acwColSlug')">Copy Path/Slug</button>
                    <button type="button" class="button" onclick="acwCopyColumn('acwColType')">Copy Type</button>
                    <button type="button" class="button" onclick="acwCopyColumn('acwColID')">Copy Post ID</button>
                    <button type="button" class="button" onclick="acwCopyColumn('acwColTitle')">Copy Title</button>
                    <button type="button" class="button" onclick="acwCopyColumn('acwColStatus')">Copy Status</button>
                    <button type="button" class="button" onclick="acwCopyColumn('acwColPermalink')">Copy Permalink</button>
                    <button type="button" class="button button-secondary" onclick="acwCopyCSV()">Copy Full CSV</button>
                </div>

                <?php
                // Hidden textareas holding newline separated data for each column
                $newline = "\n";
                $make_lines = function(array $arr) use ($newline) {
                    // Normalize line breaks and strip CR to avoid double spacing
                    $clean = array_map(function($v){
                        $v = is_string($v) ? $v : '';
                        $v = str_replace(["\r\n", "\r"], "\n", $v);
                        // Sheets is fine with raw newlines in a cell if pasted, but for column copy we want one per row
                        return trim($v);
                    }, $arr);
                    return implode($newline, $clean);
                };
                ?>
                <textarea id="acwColInput" style="position:absolute; left:-9999px;"><?php echo esc_textarea($make_lines($col_input)); ?></textarea>
                <textarea id="acwColSlug" style="position:absolute; left:-9999px;"><?php echo esc_textarea($make_lines($col_slug)); ?></textarea>
                <textarea id="acwColType" style="position:absolute; left:-9999px;"><?php echo esc_textarea($make_lines($col_type)); ?></textarea>
                <textarea id="acwColID" style="position:absolute; left:-9999px;"><?php echo esc_textarea($make_lines($col_id)); ?></textarea>
                <textarea id="acwColTitle" style="position:absolute; left:-9999px;"><?php echo esc_textarea($make_lines($col_title)); ?></textarea>
                <textarea id="acwColStatus" style="position:absolute; left:-9999px;"><?php echo esc_textarea($make_lines($col_status)); ?></textarea>
                <textarea id="acwColPermalink" style="position:absolute; left:-9999px;"><?php echo esc_textarea($make_lines($col_permalink)); ?></textarea>

                <?php
                // Hidden CSV textarea
                ob_start();
                $fh = fopen('php://output', 'w');
                fputcsv($fh, ['Input', 'Detected Path/Slug', 'Type', 'Post ID', 'Title', 'Status', 'Permalink']);
                foreach ($csv_rows as $r) fputcsv($fh, $r);
                $csv = ob_get_clean();
                ?>
                <textarea id="acwCsvData" style="position:absolute; left:-9999px;"><?php echo esc_textarea($csv); ?></textarea>
            </div>

            <div style="overflow:auto; margin-top:16px;">
                <table class="widefat fixed striped" style="min-width:940px;">
                    <thead>
                        <tr>
                            <th style="white-space:nowrap;">#</th>
                            <th>Input</th>
                            <th>Detected Path/Slug</th>
                            <th>Type</th>
                            <th>Post ID</th>
                            <th>Title</th>
                            <th>Status</th>
                            <th style="white-space:nowrap;">Edit</th>
                            <th style="white-space:nowrap;">View</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($results as $i => $row):
                        $post_id   = $row['post_id'];
                        $ptype     = $row['post_type'] ?: '';
                        $title     = $post_id ? get_the_title($post_id) : '';
                        $status    = $post_id ? get_post_status($post_id) : '';
                        $edit_link = $post_id ? get_edit_post_link($post_id, '') : '';
                        $view_link = $post_id ? get_permalink($post_id) : '';
                        ?>
                        <tr>
                            <td><?php echo (int)($i + 1); ?></td>
                            <td style="word-break:break-all;"><?php echo esc_html($row['input']); ?></td>
                            <td><?php echo esc_html($row['path_or_slug']); ?></td>
                            <td><?php echo esc_html($ptype); ?></td>
                            <td><?php echo $post_id ? (int)$post_id : '<span style="color:#c00;">not found</span>'; ?></td>
                            <td><?php echo esc_html($title); ?></td>
                            <td><?php echo esc_html($status); ?></td>
                            <td>
                                <?php if ($edit_link): ?>
                                    <a class="button button-small" href="<?php echo esc_url($edit_link); ?>">Edit</a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($view_link): ?>
                                    <a class="button button-small" href="<?php echo esc_url($view_link); ?>" target="_blank" rel="noopener">View</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <script>
                function acwCopyCSV() {
                    acwCopyFromTextarea('acwCsvData', 'CSV copied to clipboard');
                }
                function acwCopyColumn(id) {
                    acwCopyFromTextarea(id, 'Column copied to clipboard');
                }
                function acwCopyFromTextarea(id, msg) {
                    var ta = document.getElementById(id);
                    if (!ta) return;
                    ta.focus();
                    ta.select();
                    ta.setSelectionRange(0, ta.value.length);
                    var ok = document.execCommand('copy');
                    if (!ok && navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(ta.value).then(function(){ alert(msg); }).catch(function(){ alert('Copy failed'); });
                        return;
                    }
                    alert(msg);
                }
            </script>
        <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $nonce_ok): ?>
            <p>No lines provided or nothing matched.</p>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Parse a line that could be a URL, slug, path, or CSV "slug, url".
 * Returns array with path_or_slug and is_url flags.
 */
function acw_parse_line($line) {
    $original = $line;

    // CSV support: "slug, url" or "url, slug"
    if (strpos($line, ',') !== false) {
        $parts = array_map('trim', explode(',', $line));
        foreach ($parts as $p) {
            if (filter_var($p, FILTER_VALIDATE_URL)) {
                $line = $p;
                break;
            }
        }
        if ($line === $original) $line = $parts[0];
    }

    $is_url = filter_var($line, FILTER_VALIDATE_URL) ? true : false;

    if ($is_url) {
        $path = wp_parse_url($line, PHP_URL_PATH);
        $path = is_string($path) ? $path : '';
        $path = trim($path, "/ \t\n\r\0\x0B");
        return [
            'path_or_slug' => $path,
            'is_url'       => true,
        ];
    }

    $path = trim($line);
    $path = trim($path, "/ \t\n\r\0\x0B");

    return [
        'path_or_slug' => $path,
        'is_url'       => false,
    ];
}

/**
 * Attempt to find a post by a path or slug across public post types.
 * Returns array with post_id and post_type if found.
 */
function acw_lookup_post($parsed) {
    $post_id = 0;
    $post_type = '';

    $public_types = get_post_types(['public' => true], 'names');
    $preferred = array_unique(array_merge(['page', 'post'], array_values($public_types)));

    $path = $parsed['path_or_slug'];

    if ($path !== '') {
        $pid = acw_get_by_path($path, $preferred);
        if (!$pid && strpos($path, '/') !== false) {
            $last = basename($path);
            $pid = acw_get_by_path($last, $preferred);
        }
        if ($pid) $post_id = intval($pid);
    }

    if (!$post_id && $path !== '') {
        $name = basename($path);
        $q = new WP_Query([
            'name'           => sanitize_title($name),
            'post_type'      => $preferred,
            'post_status'    => ['publish', 'draft', 'pending', 'future', 'private'],
            'posts_per_page' => 1,
            'no_found_rows'  => true,
            'fields'         => 'ids',
        ]);
        if (!empty($q->posts)) $post_id = intval($q->posts[0]);
        wp_reset_postdata();
    }

    if ($post_id) $post_type = get_post_type($post_id);

    return [
        'post_id'   => $post_id ?: 0,
        'post_type' => $post_type ?: '',
    ];
}

/**
 * Helper that tries get_page_by_path with increasing specificity.
 */
function acw_get_by_path($path, $post_types) {
    $pid = get_page_by_path($path, OBJECT, $post_types);
    if ($pid instanceof WP_Post) return $pid->ID;

    $san = implode('/', array_map('sanitize_title', array_filter(explode('/', $path))));
    if ($san && $san !== $path) {
        $pid = get_page_by_path($san, OBJECT, $post_types);
        if ($pid instanceof WP_Post) return $pid->ID;
    }

    return 0;
}