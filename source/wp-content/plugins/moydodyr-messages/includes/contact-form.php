<?php
defined('ABSPATH') || exit;

function md_messages_owned_form($form): bool
{
    $id = md_messages_positive_id(get_option('md_messages_cf7_form_id', 0));
    return $id > 0 && $form instanceof WPCF7_ContactForm && (int) $form->id() === $id;
}

function md_messages_form_configured($form): bool
{
    if (!md_messages_owned_form($form) || !$form->is_true('skip_mail') || $form->is_true('demo_mode') || get_post_status($form->id()) !== 'publish') return false;
    $expected = ['md_name' => 'text*', 'md_email' => 'email*', 'md_message' => 'textarea*'];
    $found = []; $limits = [];
    foreach ($form->scan_form_tags() as $tag) {
        if ($tag->basetype === 'submit') continue;
        if (!isset($expected[$tag->name]) || $expected[$tag->name] !== $tag->type || isset($found[$tag->name])) return false;
        $found[$tag->name] = true;
        $limits[$tag->name] = ['min' => (int) $tag->get_minlength_option('-1'), 'max' => (int) $tag->get_maxlength_option($tag->basetype === 'textarea' ? '2000' : '400')];
    }
    return count($found) === 3 && md_messages_field_limits_valid($limits);
}

function md_messages_field_limits_valid(array $limits): bool
{
    // CF7 and HTML count UTF-16 code units; storage limits count Unicode code points.
    foreach (['md_name' => 400, 'md_email' => 254, 'md_message' => 20000] as $name => $minimum_max) {
        if (!isset($limits[$name]['min'], $limits[$name]['max']) || !is_int($limits[$name]['min']) || !is_int($limits[$name]['max'])) return false;
        if ($limits[$name]['min'] > 1 || $limits[$name]['max'] < $minimum_max) return false;
    }
    return true;
}

function md_messages_form_ready($ready, $form_id): bool
{
    $id = md_messages_positive_id($form_id);
    if (!$id || $id !== md_messages_positive_id(get_option('md_messages_cf7_form_id', 0)) || !class_exists('WPCF7_ContactForm') || !class_exists('WPCF7_Submission')) return false;
    $current = WPCF7_ContactForm::get_current();
    $form = $current && (int) $current->id() === $id ? $current : WPCF7_ContactForm::get_instance($id);
    return md_messages_form_configured($form) && md_messages_schema_ready();
}

function md_messages_validate_contact_form($result, $tags)
{
    if (!class_exists('WPCF7_ContactForm')) return $result;
    $form = WPCF7_ContactForm::get_current();
    if (!md_messages_owned_form($form)) return $result;
    $map = ['md_name' => 'sender_name', 'md_email' => 'sender_email', 'md_message' => 'message'];
    $input = [];
    foreach ($map as $name => $key) $input[$key] = array_key_exists($name, $_POST) ? wp_unslash($_POST[$name]) : null;
    $validation = md_messages_validate($input);
    foreach ($tags as $tag) {
        if (isset($map[$tag->name], $validation['errors'][$map[$tag->name]])) $result->invalidate($tag, $validation['errors'][$map[$tag->name]]);
    }
    return $result;
}

function md_messages_before_send($form, &$abort, $submission): void
{
    if ($abort || !md_messages_owned_form($form)) return;
    static $seen;
    $seen ??= new WeakMap();
    if (!$submission instanceof WPCF7_Submission) { $abort = true; return; }
    if (isset($seen[$submission])) {
        if (!$seen[$submission]) { $abort = true; $submission->set_response('Не удалось сохранить сообщение. Попробуйте позже.'); }
        return;
    }
    if (!md_messages_form_configured($form) || !md_messages_schema_ready()) {
        $seen[$submission] = false;
        $abort = true;
        $submission->set_response('Не удалось сохранить сообщение. Попробуйте позже.');
        return;
    }
    $input = [];
    foreach (['md_name' => 'sender_name', 'md_email' => 'sender_email', 'md_message' => 'message'] as $name => $key) $input[$key] = $submission->get_posted_data($name);
    $saved = md_messages_insert($input);
    $seen[$submission] = !is_wp_error($saved);
    if (!$seen[$submission]) { $abort = true; $submission->set_response('Не удалось сохранить сообщение. Попробуйте позже.'); }
}

function md_messages_skip_mail($skip, $form): bool
{
    return md_messages_owned_form($form) ? true : (bool) $skip;
}
