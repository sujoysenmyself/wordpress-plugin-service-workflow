<?php
/**
 * Plugin Name: WP Service Workflow Manager
 * Description: Create reusable service workflows, assign jobs to technicians, collect field evidence, and track completion from WordPress.
 * Version: 1.0.0
 * Author: Sujoy Sen
 * License: GPL-2.0-or-later
 * Text Domain: wp-service-workflow-manager
 */

if (!defined('ABSPATH')) exit;

final class WPSWM_Plugin {
    const VERSION = '1.0.0';
    const WORKFLOW = 'swm_workflow';
    const JOB = 'swm_job';
    const NONCE_ACTION = 'swm_save_job_update';

    public function __construct() {
        add_action('init', [$this, 'register_content_types']);
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post_' . self::WORKFLOW, [$this, 'save_workflow'], 10, 2);
        add_action('save_post_' . self::JOB, [$this, 'save_job'], 10, 2);
        add_filter('manage_' . self::JOB . '_posts_columns', [$this, 'job_columns']);
        add_action('manage_' . self::JOB . '_posts_custom_column', [$this, 'job_column_content'], 10, 2);
        add_shortcode('service_job_portal', [$this, 'portal_shortcode']);
        add_action('init', [$this, 'handle_portal_submission']);
        add_action('admin_notices', [$this, 'admin_notice']);
        add_action('wp_enqueue_scripts', [$this, 'register_front_assets']);
    }

    public function register_content_types() {
        register_post_type(self::WORKFLOW, [
            'labels' => ['name' => 'Workflows', 'singular_name' => 'Workflow', 'add_new_item' => 'Create Workflow', 'edit_item' => 'Edit Workflow'],
            'public' => false, 'show_ui' => true, 'show_in_menu' => 'swm-dashboard',
            'supports' => ['title'], 'capability_type' => 'post', 'map_meta_cap' => true,
        ]);
        register_post_type(self::JOB, [
            'labels' => ['name' => 'Service Jobs', 'singular_name' => 'Service Job', 'add_new_item' => 'Create Service Job', 'edit_item' => 'Edit Service Job'],
            'public' => false, 'show_ui' => true, 'show_in_menu' => 'swm-dashboard',
            'supports' => ['title'], 'capability_type' => 'post', 'map_meta_cap' => true,
        ]);
    }

    public function add_meta_boxes() {
        add_meta_box('swm_workflow_settings', 'Workflow Configuration', [$this, 'workflow_box'], self::WORKFLOW, 'normal', 'high');
        add_meta_box('swm_job_details', 'Job Details & Assignment', [$this, 'job_box'], self::JOB, 'normal', 'high');
        add_meta_box('swm_job_progress', 'Job Progress', [$this, 'job_progress_box'], self::JOB, 'side', 'default');
    }

    private function meta($post_id, $key, $default = '') {
        $value = get_post_meta($post_id, $key, true);
        return $value === '' ? $default : $value;
    }

    public function workflow_box($post) {
        wp_nonce_field('swm_save_workflow', 'swm_workflow_nonce');
        $steps = $this->meta($post->ID, '_swm_steps', "Job assigned\nTechnician visit\nInspection completed\nWork completed\nCustomer confirmation");
        $fields = $this->meta($post->ID, '_swm_fields', "Equipment brand|text|required\nEquipment model|text|optional\nService notes|textarea|required");
        echo '<p>Create the steps technicians must complete. Enter one step per line, in order.</p>';
        echo '<textarea name="swm_steps" rows="7" style="width:100%">' . esc_textarea($steps) . '</textarea>';
        echo '<hr><p><strong>Custom job fields</strong> — one per line in this format: <code>Field label|text</code>, <code>Field label|textarea|required</code>, or <code>Field label|number|optional</code>.</p>';
        echo '<textarea name="swm_fields" rows="6" style="width:100%">' . esc_textarea($fields) . '</textarea>';
        echo '<p class="description">Supported field types: text, textarea, number, date, email. Add|required to make a field mandatory.</p>';
    }

    public function save_workflow($post_id, $post) {
        if (!isset($_POST['swm_workflow_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['swm_workflow_nonce'])), 'swm_save_workflow')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        $steps = isset($_POST['swm_steps']) ? sanitize_textarea_field(wp_unslash($_POST['swm_steps'])) : '';
        $fields = isset($_POST['swm_fields']) ? sanitize_textarea_field(wp_unslash($_POST['swm_fields'])) : '';
        update_post_meta($post_id, '_swm_steps', $steps);
        update_post_meta($post_id, '_swm_fields', $fields);
    }

    public function job_box($post) {
        wp_nonce_field('swm_save_job', 'swm_job_nonce');
        $workflow_id = (int) $this->meta($post->ID, '_swm_workflow');
        $technician = (int) $this->meta($post->ID, '_swm_technician');
        $users = get_users(['role__in' => ['administrator', 'editor', 'author', 'swm_technician'], 'orderby' => 'display_name']);
        $workflows = get_posts(['post_type' => self::WORKFLOW, 'post_status' => 'publish', 'numberposts' => -1]);
        echo '<p><label><strong>Workflow</strong><br><select name="swm_workflow" style="width:100%"><option value="">Select workflow</option>';
        foreach ($workflows as $workflow) printf('<option value="%d" %s>%s</option>', $workflow->ID, selected($workflow_id, $workflow->ID, false), esc_html($workflow->post_title));
        echo '</select></label></p>';
        echo '<p><label><strong>Assign technician</strong><br><select name="swm_technician" style="width:100%"><option value="">Unassigned</option>';
        foreach ($users as $user) printf('<option value="%d" %s>%s</option>', $user->ID, selected($technician, $user->ID, false), esc_html($user->display_name));
        echo '</select></label></p>';
        $fields = [
            'customer' => ['Customer name', 'text'],
            'phone' => ['Customer phone', 'text'],
            'email' => ['Customer email', 'email'],
            'address' => ['Service address', 'textarea'],
            'service_date' => ['Scheduled date', 'date'],
        ];
        foreach ($fields as $key => $config) {
            $value = $this->meta($post->ID, '_swm_' . $key);
            echo '<p><label><strong>' . esc_html($config[0]) . '</strong><br>';
            if ($config[1] === 'textarea') echo '<textarea name="swm_' . esc_attr($key) . '" rows="2" style="width:100%">' . esc_textarea($value) . '</textarea>';
            else echo '<input type="' . esc_attr($config[1]) . '" name="swm_' . esc_attr($key) . '" value="' . esc_attr($value) . '" style="width:100%">';
            echo '</label></p>';
        }
        $workflow_fields = $workflow_id ? $this->parse_fields($this->meta($workflow_id, '_swm_fields')) : [];
        if ($workflow_fields) {
            echo '<hr><h4>Workflow-specific information</h4>';
            foreach ($workflow_fields as $i => $field) {
                $key = '_swm_custom_' . $i;
                $value = $this->meta($post->ID, $key);
                echo '<p><label><strong>' . esc_html($field['label']) . ($field['required'] ? ' *' : '') . '</strong><br>';
                if ($field['type'] === 'textarea') echo '<textarea name="swm_custom_' . (int)$i . '" rows="2" style="width:100%">' . esc_textarea($value) . '</textarea>';
                else echo '<input type="' . esc_attr($field['type']) . '" name="swm_custom_' . (int)$i . '" value="' . esc_attr($value) . '" style="width:100%">';
                echo '</label></p>';
            }
        }
    }

    public function save_job($post_id, $post) {
        if (!isset($_POST['swm_job_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['swm_job_nonce'])), 'swm_save_job')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        $simple = ['workflow' => 'absint', 'technician' => 'absint', 'customer' => 'sanitize_text_field', 'phone' => 'sanitize_text_field', 'email' => 'sanitize_email', 'address' => 'sanitize_textarea_field', 'service_date' => 'sanitize_text_field'];
        foreach ($simple as $key => $sanitize) {
            $value = isset($_POST['swm_' . $key]) ? call_user_func($sanitize, wp_unslash($_POST['swm_' . $key])) : '';
            update_post_meta($post_id, '_swm_' . $key, $value);
        }
        $workflow_id = (int) get_post_meta($post_id, '_swm_workflow', true);
        $fields = $workflow_id ? $this->parse_fields($this->meta($workflow_id, '_swm_fields')) : [];
        foreach ($fields as $i => $field) {
            $raw = isset($_POST['swm_custom_' . $i]) ? wp_unslash($_POST['swm_custom_' . $i]) : '';
            $value = $field['type'] === 'textarea' ? sanitize_textarea_field($raw) : sanitize_text_field($raw);
            update_post_meta($post_id, '_swm_custom_' . $i, $value);
        }
        if (!get_post_meta($post_id, '_swm_status', true)) update_post_meta($post_id, '_swm_status', 'pending');
        if (!get_post_meta($post_id, '_swm_step', true)) update_post_meta($post_id, '_swm_step', 0);
    }

    public function job_progress_box($post) {
        $status = $this->meta($post->ID, '_swm_status', 'pending');
        $step = (int) $this->meta($post->ID, '_swm_step', 0);
        $workflow_id = (int) $this->meta($post->ID, '_swm_workflow');
        $steps = $workflow_id ? $this->parse_steps($this->meta($workflow_id, '_swm_steps')) : [];
        echo '<p><strong>Status:</strong> ' . esc_html(ucfirst(str_replace('_', ' ', $status))) . '</p>';
        echo '<p><strong>Progress:</strong> ' . esc_html(min($step, count($steps))) . ' / ' . esc_html(count($steps)) . ' steps completed</p>';
        if ($steps) {
            echo '<ol style="margin-left:20px">';
            foreach ($steps as $i => $label) echo '<li>' . ($i < $step ? '✓ ' : '') . esc_html($label) . '</li>';
            echo '</ol>';
        }
    }

    public function job_columns($columns) {
        $columns['swm_customer'] = 'Customer';
        $columns['swm_workflow'] = 'Workflow';
        $columns['swm_technician'] = 'Technician';
        $columns['swm_status'] = 'Status';
        return $columns;
    }

    public function job_column_content($column, $post_id) {
        if ($column === 'swm_customer') echo esc_html($this->meta($post_id, '_swm_customer'));
        if ($column === 'swm_workflow') echo esc_html(get_the_title((int)$this->meta($post_id, '_swm_workflow')));
        if ($column === 'swm_technician') { $u = get_user_by('id', (int)$this->meta($post_id, '_swm_technician')); echo $u ? esc_html($u->display_name) : '—'; }
        if ($column === 'swm_status') echo esc_html(ucfirst(str_replace('_', ' ', $this->meta($post_id, '_swm_status', 'pending'))));
    }

    private function parse_steps($raw) {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$raw))));
    }

    private function parse_fields($raw) {
        $result = [];
        foreach (preg_split('/\r\n|\r|\n/', (string)$raw) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (empty($parts[0])) continue;
            $type = isset($parts[1]) ? strtolower($parts[1]) : 'text';
            if (!in_array($type, ['text', 'textarea', 'number', 'date', 'email'], true)) $type = 'text';
            $result[] = ['label' => sanitize_text_field($parts[0]), 'type' => $type, 'required' => isset($parts[2]) && strtolower($parts[2]) === 'required'];
        }
        return $result;
    }

    public function register_front_assets() {
        wp_register_style('swm-portal', false, [], self::VERSION);
        wp_enqueue_style('swm-portal');
        wp_add_inline_style('swm-portal', '.swm-wrap{max-width:1000px;margin:24px auto;font:inherit}.swm-card{border:1px solid #ddd;border-radius:12px;padding:18px;margin:14px 0;background:#fff}.swm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.swm-wrap input,.swm-wrap textarea,.swm-wrap select{width:100%;max-width:100%;padding:10px;border:1px solid #bbb;border-radius:6px;box-sizing:border-box}.swm-wrap button{background:#1d4ed8;color:#fff;border:0;padding:11px 16px;border-radius:6px;cursor:pointer}.swm-muted{color:#666;font-size:.92em}.swm-progress{height:8px;background:#eee;border-radius:9px;overflow:hidden}.swm-progress span{display:block;height:100%;background:#16a34a}');
    }

    public function portal_shortcode($atts) {
        if (!is_user_logged_in()) return '<div class="swm-wrap"><p>Please log in to view your assigned service jobs.</p></div>';
        $user_id = get_current_user_id();
        $job_id = isset($_GET['swm_job']) ? absint($_GET['swm_job']) : 0;
        ob_start();
        echo '<div class="swm-wrap"><h2>My Service Jobs</h2>';
        if ($job_id) {
            $job = get_post($job_id);
            if (!$job || $job->post_type !== self::JOB || ((int)$this->meta($job_id, '_swm_technician') !== $user_id && !current_user_can('manage_options'))) {
                echo '<p>You do not have permission to view this job.</p>';
            } else {
                $this->render_portal_job($job_id);
            }
        } else {
            $jobs = get_posts(['post_type' => self::JOB, 'post_status' => 'publish', 'numberposts' => 100, 'meta_key' => '_swm_technician', 'meta_value' => $user_id]);
            if (!$jobs) echo '<div class="swm-card">No jobs have been assigned to you.</div>';
            foreach ($jobs as $job) {
                $status = $this->meta($job->ID, '_swm_status', 'pending');
                $url = add_query_arg('swm_job', $job->ID, get_permalink());
                echo '<div class="swm-card"><h3>' . esc_html($job->post_title) . '</h3><p>' . esc_html($this->meta($job->ID, '_swm_customer')) . ' · ' . esc_html($this->meta($job->ID, '_swm_service_date')) . '</p><p>Status: <strong>' . esc_html(ucfirst(str_replace('_', ' ', $status))) . '</strong></p><a href="' . esc_url($url) . '">Open job →</a></div>';
            }
        }
        echo '</div>';
        return ob_get_clean();
    }

    private function render_portal_job($job_id) {
        $workflow_id = (int) $this->meta($job_id, '_swm_workflow');
        $steps = $workflow_id ? $this->parse_steps($this->meta($workflow_id, '_swm_steps')) : [];
        $current = (int) $this->meta($job_id, '_swm_step', 0);
        $status = $this->meta($job_id, '_swm_status', 'pending');
        echo '<p><a href="' . esc_url(remove_query_arg('swm_job')) . '">← Back to jobs</a></p>';
        echo '<div class="swm-card"><h3>' . esc_html(get_the_title($job_id)) . '</h3><p><strong>Customer:</strong> ' . esc_html($this->meta($job_id, '_swm_customer')) . '</p><p><strong>Phone:</strong> ' . esc_html($this->meta($job_id, '_swm_phone')) . '</p><p><strong>Address:</strong> ' . nl2br(esc_html($this->meta($job_id, '_swm_address'))) . '</p><p><strong>Workflow:</strong> ' . esc_html(get_the_title($workflow_id)) . '</p>';
        $percent = $steps ? round(($current / count($steps)) * 100) : 0;
        echo '<p>' . esc_html($percent) . '% complete · ' . esc_html(ucfirst(str_replace('_', ' ', $status))) . '</p><div class="swm-progress"><span style="width:' . esc_attr($percent) . '%"></span></div></div>';
        if ($steps) {
            echo '<div class="swm-card"><h3>Workflow checklist</h3><ol>';
            foreach ($steps as $i => $step) echo '<li>' . ($i < $current ? '✓ ' : '') . esc_html($step) . '</li>';
            echo '</ol>';
            if ($current < count($steps) && $status !== 'completed') {
                echo '<form method="post" enctype="multipart/form-data">';
                wp_nonce_field(self::NONCE_ACTION . '_' . $job_id, 'swm_portal_nonce');
                echo '<input type="hidden" name="swm_portal_job" value="' . esc_attr($job_id) . '">';
                echo '<p><label>Work notes<textarea name="swm_notes" rows="3"></textarea></label></p>';
                echo '<p><label>Attach photo (optional)<input type="file" name="swm_evidence" accept="image/*"></label></p>';
                echo '<button type="submit" name="swm_complete_step" value="1">Complete current step</button></form>';
            } elseif ($status === 'completed') echo '<p><strong>This job has been completed.</strong></p>';
        }
        $history = get_post_meta($job_id, '_swm_history', true);
        if (is_array($history) && $history) {
            echo '<div class="swm-card"><h3>Activity history</h3>';
            foreach (array_reverse($history) as $entry) {
                echo '<p><strong>' . esc_html($entry['step']) . '</strong><br><span class="swm-muted">' . esc_html($entry['date']) . ' · ' . esc_html($entry['user']) . '</span>';
                if (!empty($entry['notes'])) echo '<br>' . esc_html($entry['notes']);
                if (!empty($entry['attachment'])) echo '<br><a href="' . esc_url($entry['attachment']) . '" target="_blank" rel="noopener">View attached photo</a>';
                echo '</p><hr>';
            }
            echo '</div>';
        }
        if ($status === 'completed') {
            $ack = $this->meta($job_id, '_swm_customer_ack');
            echo '<div class="swm-card"><h3>Customer confirmation</h3>';
            if ($ack) echo '<p>Confirmed by ' . esc_html($ack) . '.</p>';
            elseif (current_user_can('manage_options')) echo '<form method="post">' . wp_nonce_field('swm_admin_ack_' . $job_id, 'swm_ack_nonce', true, false) . '<input type="hidden" name="swm_ack_job" value="' . esc_attr($job_id) . '"><label>Customer name<input name="swm_ack_name" required></label><p><button name="swm_save_ack" value="1">Record customer confirmation</button></p></form>';
            echo '</div>';
        }
    }

    public function handle_portal_submission() {
        if (isset($_POST['swm_complete_step'], $_POST['swm_portal_job'])) {
            $job_id = absint($_POST['swm_portal_job']);
            if (!isset($_POST['swm_portal_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['swm_portal_nonce'])), self::NONCE_ACTION . '_' . $job_id)) return;
            if (!is_user_logged_in() || ((int)$this->meta($job_id, '_swm_technician') !== get_current_user_id() && !current_user_can('manage_options'))) return;
            $workflow_id = (int)$this->meta($job_id, '_swm_workflow');
            $steps = $workflow_id ? $this->parse_steps($this->meta($workflow_id, '_swm_steps')) : [];
            $current = (int)$this->meta($job_id, '_swm_step', 0);
            if (!isset($steps[$current])) return;
            $attachment_url = '';
            if (!empty($_FILES['swm_evidence']['name'])) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
                $attachment = media_handle_upload('swm_evidence', $job_id);
                if (!is_wp_error($attachment)) $attachment_url = wp_get_attachment_url($attachment);
            }
            $history = get_post_meta($job_id, '_swm_history', true);
            if (!is_array($history)) $history = [];
            $history[] = [
                'step' => $steps[$current],
                'date' => current_time('mysql'),
                'user' => wp_get_current_user()->display_name,
                'notes' => isset($_POST['swm_notes']) ? sanitize_textarea_field(wp_unslash($_POST['swm_notes'])) : '',
                'attachment' => esc_url_raw($attachment_url),
            ];
            update_post_meta($job_id, '_swm_history', $history);
            $next = $current + 1;
            update_post_meta($job_id, '_swm_step', $next);
            update_post_meta($job_id, '_swm_status', $next >= count($steps) ? 'completed' : 'in_progress');
            $redirect = wp_get_referer() ? wp_get_referer() : home_url('/');
            wp_safe_redirect(add_query_arg('swm_updated', '1', $redirect));
            exit;
        }
        if (isset($_POST['swm_save_ack'], $_POST['swm_ack_job'])) {
            $job_id = absint($_POST['swm_ack_job']);
            if (!current_user_can('manage_options') || !isset($_POST['swm_ack_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['swm_ack_nonce'])), 'swm_admin_ack_' . $job_id)) return;
            update_post_meta($job_id, '_swm_customer_ack', sanitize_text_field(wp_unslash($_POST['swm_ack_name'])));
            wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url());
            exit;
        }
    }

    public function admin_notice() {
        if (isset($_GET['swm_updated']) && current_user_can('read')) echo '<div class="notice notice-success is-dismissible"><p>Job progress saved.</p></div>';
    }
}

new WPSWM_Plugin();

register_activation_hook(__FILE__, function() {
    add_role('swm_technician', 'Service Technician', ['read' => true, 'upload_files' => true]);
    flush_rewrite_rules();
});
register_deactivation_hook(__FILE__, function() { flush_rewrite_rules(); });
