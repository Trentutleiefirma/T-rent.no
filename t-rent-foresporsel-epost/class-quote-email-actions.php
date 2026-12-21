<?php

namespace TRent_Foresporsel;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Approve or decline RnB quote requests straight from the notification email.
 *
 * RnB sends the owner a "new quote request" email. This class adds two
 * buttons to that email, "Godkjenn" and "Avslå", without changing RnB's own
 * code or templates. The buttons open a small confirmation page on the site
 * (no WordPress login needed) that is protected by a signed, expiring link
 * which only works for that one quote.
 *
 * Nothing is changed by simply opening a link: email scanners and link
 * trackers (Brevo, Gmail, Outlook) may open links automatically, so the
 * decision is only made when the confirmation button on the page is pressed.
 *
 * Approving does the same as choosing "Accepted" in RnB's quote screen and
 * pressing "Update Quote": the quote gets the status quote-accepted and the
 * customer receives RnB's own "quote accepted" email with the payment link.
 * Declining sets quote-cancelled, and the reason can be sent to the customer
 * as a quote message, in the same way as a reply written in wp-admin.
 */
final class Quote_Email_Actions
{
    const QUERY_QUOTE       = 't_rent_quote';
    const QUERY_EXPIRES     = 't_rent_quote_exp';
    const QUERY_SIGNATURE   = 't_rent_quote_sig';
    const QUERY_VIEW        = 't_rent_quote_do';
    const QUERY_DONE        = 't_rent_quote_done';
    const SECRET_OPTION     = 't_rent_quote_action_secret';
    const DECISION_META     = '_t_rent_quote_decision';
    const LINK_LIFETIME     = 30 * DAY_IN_SECONDS;
    const NOTE_MAX_LENGTH   = 2000;

    /**
     * RnB email methods whose recipient is the shop owner. The buttons are
     * only ever added to these, never to an email sent to a customer.
     */
    const OWNER_EMAIL_METHODS = [
        'owner_notify_place_quote_request',
        'customer_reply_message',
    ];

    const OPEN_STATUSES = ['quote-pending', 'quote-processing', 'quote-on-hold'];

    public static function init()
    {
        // Before RnB's own quote details (priority 10), so the buttons sit
        // right under "Vis tilbud" at the top of the email.
        add_action('request_quote_item_details_template', [__CLASS__, 'render_email_buttons'], 5);
        add_action('template_redirect', [__CLASS__, 'maybe_render_page'], 0);
        add_action('add_meta_boxes_request_quote', [__CLASS__, 'register_meta_box']);
    }

    /* ------------------------------------------------------------------
     * Email buttons
     * ------------------------------------------------------------------ */

    public static function render_email_buttons($quote_id)
    {
        $quote_id = absint($quote_id);
        if ($quote_id <= 0 || get_post_type($quote_id) !== 'request_quote') {
            return;
        }

        if (!self::is_open_status(get_post_status($quote_id))) {
            return;
        }

        if (!self::is_owner_email_context()) {
            return;
        }

        $approve_url = self::action_url($quote_id, 'approve');
        $cancel_url = self::action_url($quote_id, 'cancel');

        $button = 'display:inline-block;min-width:150px;padding:0 22px;border-radius:6px;color:#ffffff;'
            . 'font-family:Helvetica,Arial,sans-serif;font-size:15px;font-weight:bold;line-height:46px;'
            . 'text-align:center;text-decoration:none;-webkit-text-size-adjust:none;';

        echo '<table width="100%" cellpadding="0" cellspacing="0" role="presentation">';
        echo '<tr><td align="center" valign="top" style="background:#ffffff;border-bottom:1px solid #e5e5e5;padding:28px 12px 30px;">';
        echo '<p style="margin:0 0 6px;font-family:Helvetica,Arial,sans-serif;font-size:18px;font-weight:bold;color:#111827;">Behandle forespørsel #' . esc_html((string) $quote_id) . '</p>';
        echo '<p style="margin:0 0 18px;font-family:Helvetica,Arial,sans-serif;font-size:14px;color:#6b7280;">Godkjenn eller avslå direkte, uten å logge inn.</p>';
        echo '<table cellpadding="0" cellspacing="0" role="presentation"><tr>';
        echo '<td style="padding:6px;"><a href="' . esc_url($approve_url) . '" style="' . $button . 'background-color:#15803d;">&#10003; Godkjenn</a></td>';
        echo '<td style="padding:6px;"><a href="' . esc_url($cancel_url) . '" style="' . $button . 'background-color:#b91c1c;">&#10005; Avslå</a></td>';
        echo '</tr></table>';
        echo '<p style="margin:16px 0 0;font-family:Helvetica,Arial,sans-serif;font-size:12px;color:#9ca3af;">«Godkjenn» godkjenner med én gang, og kunden får e-post. Ved «Avslå» kan du skrive en begrunnelse. Lenkene gjelder bare denne forespørselen og utløper etter ' . esc_html((string) self::link_lifetime_days()) . ' dager.</p>';
        echo '</td></tr></table>';
    }

    /**
     * True only while RnB renders an email to the shop owner.
     *
     * The RnB action that renders the quote details is used both in emails to
     * the customer and to the owner, and it does not say which. The calling
     * RnB email method and its recipient tell them apart. If anything looks
     * unexpected, no buttons are added.
     */
    private static function is_owner_email_context()
    {
        $owner_addresses = self::owner_addresses();
        if (empty($owner_addresses)) {
            return false;
        }

        $frames = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 25);
        foreach ($frames as $frame) {
            if (!isset($frame['class'], $frame['function'])) {
                continue;
            }

            if (ltrim((string) $frame['class'], '\\') !== 'REDQ_RnB\\Email') {
                continue;
            }

            if (in_array($frame['function'], ['request_quote_item_details_template', 'request_quote_item_details'], true)) {
                continue;
            }

            if (!in_array($frame['function'], self::OWNER_EMAIL_METHODS, true)) {
                return false;
            }

            $recipients = self::parse_addresses(isset($frame['args'][0]) ? $frame['args'][0] : '');
            if (empty($recipients)) {
                return false;
            }

            foreach ($recipients as $recipient) {
                if (!in_array($recipient, $owner_addresses, true)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    private static function owner_addresses()
    {
        $addresses = [];
        if (function_exists('rnb_get_quote_admin_profile')) {
            $profile = rnb_get_quote_admin_profile();
            if (is_array($profile) && isset($profile['email'])) {
                $addresses[] = $profile['email'];
            }
        }
        $addresses[] = get_option('admin_email');

        $addresses = apply_filters('t_rent_quote_owner_emails', $addresses);

        return array_values(array_unique(self::parse_addresses($addresses)));
    }

    private static function parse_addresses($value)
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            return [];
        }

        $addresses = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                continue;
            }
            if (preg_match('/<([^>]+)>/', $item, $match)) {
                $item = $match[1];
            }
            $item = strtolower(trim($item));
            if ($item !== '' && is_email($item)) {
                $addresses[] = $item;
            }
        }

        return $addresses;
    }

    /* ------------------------------------------------------------------
     * Signed links
     * ------------------------------------------------------------------ */

    public static function action_url($quote_id, $view)
    {
        $expires = time() + self::link_lifetime();

        return add_query_arg([
            self::QUERY_QUOTE     => absint($quote_id),
            self::QUERY_EXPIRES   => $expires,
            self::QUERY_SIGNATURE => self::signature($quote_id, $expires),
            self::QUERY_VIEW      => $view === 'cancel' ? 'cancel' : 'approve',
        ], home_url('/'));
    }

    private static function link_lifetime()
    {
        $lifetime = (int) apply_filters('t_rent_quote_link_lifetime', self::LINK_LIFETIME);

        return max(HOUR_IN_SECONDS, $lifetime);
    }

    private static function link_lifetime_days()
    {
        return max(1, (int) round(self::link_lifetime() / DAY_IN_SECONDS));
    }

    private static function secret()
    {
        $secret = (string) get_option(self::SECRET_OPTION, '');
        if ($secret === '') {
            $secret = wp_generate_password(64, true, true);
            if (!add_option(self::SECRET_OPTION, $secret, '', 'no')) {
                $secret = (string) get_option(self::SECRET_OPTION, '');
            }
        }

        return $secret;
    }

    private static function signature($quote_id, $expires)
    {
        return hash_hmac('sha256', 'quote-email-action|' . absint($quote_id) . '|' . absint($expires), self::secret());
    }

    /**
     * @return array{0:int,1:string} Quote ID and an error message ('' if valid).
     */
    private static function verify_request()
    {
        $quote_id = self::query_int(self::QUERY_QUOTE);
        $expires = self::query_int(self::QUERY_EXPIRES);
        $provided = isset($_GET[self::QUERY_SIGNATURE]) && is_scalar($_GET[self::QUERY_SIGNATURE])
            ? (string) wp_unslash($_GET[self::QUERY_SIGNATURE])
            : '';

        if ($quote_id <= 0 || $expires <= 0 || $provided === '') {
            return [0, 'Lenken er ufullstendig.'];
        }

        if (!hash_equals(self::signature($quote_id, $expires), $provided)) {
            return [0, 'Lenken er ugyldig.'];
        }

        if ($expires < time()) {
            return [$quote_id, 'Lenken har utløpt. Åpne forespørselen i RnB for å behandle den.'];
        }

        if (get_post_type($quote_id) !== 'request_quote') {
            return [0, 'Fant ikke forespørselen. Den kan ha blitt slettet.'];
        }

        return [$quote_id, ''];
    }

    private static function query_int($key)
    {
        return isset($_GET[$key]) && is_scalar($_GET[$key]) ? absint($_GET[$key]) : 0;
    }

    /* ------------------------------------------------------------------
     * Confirmation page
     * ------------------------------------------------------------------ */

    public static function maybe_render_page()
    {
        if (!isset($_GET[self::QUERY_QUOTE], $_GET[self::QUERY_SIGNATURE])) {
            return;
        }

        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        do_action('litespeed_control_set_nocache', 'T-Rent quote action page');
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        header('Referrer-Policy: no-referrer', true);
        header('X-Content-Type-Options: nosniff', true);
        header('X-Frame-Options: DENY', true);

        list($quote_id, $error) = self::verify_request();
        if ($error !== '') {
            status_header($quote_id > 0 ? 410 : 403);
            self::render_document('Forespørsel', function () use ($error, $quote_id) {
                self::notice($error, 'error');
                if ($quote_id > 0) {
                    self::admin_link($quote_id);
                }
            });
            exit;
        }

        if (self::is_post()) {
            $result = self::handle_post($quote_id);
            $url = remove_query_arg(self::QUERY_DONE);
            $url = add_query_arg(self::QUERY_DONE, $result, $url);
            wp_safe_redirect($url, 303);
            exit;
        }

        status_header(200);
        $view = isset($_GET[self::QUERY_VIEW]) && $_GET[self::QUERY_VIEW] === 'cancel' ? 'cancel' : 'approve';
        $done = isset($_GET[self::QUERY_DONE]) && is_scalar($_GET[self::QUERY_DONE])
            ? sanitize_key(wp_unslash($_GET[self::QUERY_DONE]))
            : '';

        if ($view === 'approve' && $done === '' && self::is_open_status((string) get_post_status($quote_id))) {
            self::render_auto_approve($quote_id);
            exit;
        }

        self::render_document('Forespørsel #' . $quote_id, function () use ($quote_id, $view, $done) {
            self::render_page_body($quote_id, $view, $done);
        });
        exit;
    }

    /**
     * One tap from the email: the page posts the approval by itself as soon
     * as it opens in a browser, so no second confirmation is needed.
     *
     * The approval is still made by a POST sent from the page's script, not
     * by the link itself. Link scanners that only fetch the URL (and run no
     * scripts) therefore cannot approve a quote by accident.
     */
    private static function render_auto_approve($quote_id)
    {
        $action = esc_url(remove_query_arg(self::QUERY_DONE));

        self::render_document('Forespørsel #' . $quote_id, function () use ($action) {
            echo '<form id="tr-auto-approve" method="post" action="' . $action . '" class="tr-card">';
            echo '<input type="hidden" name="t_rent_quote_decision" value="approve">';
            echo '<p style="margin:0 0 12px;font-weight:600">Godkjenner forespørselen …</p>';
            echo '<noscript><button class="tr-btn tr-btn-approve" type="submit">Godkjenn</button></noscript>';
            echo '</form>';
            echo '<script>document.getElementById("tr-auto-approve").submit();</script>';
        });
    }

    private static function is_post()
    {
        return isset($_SERVER['REQUEST_METHOD'])
            && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST'
            && isset($_POST['t_rent_quote_decision']);
    }

    private static function render_page_body($quote_id, $view, $done)
    {
        $status = (string) get_post_status($quote_id);
        $messages = [
            'approved'       => ['Forespørselen er godkjent. Kunden har fått e-post med lenke for å bestille og betale.', 'success'],
            'approved_nomail' => ['Forespørselen er godkjent, men e-posten til kunden kunne ikke sendes. Kontakt kunden direkte.', 'warning'],
            'cancelled'      => ['Forespørselen er avslått, og kunden har fått beskjed.', 'success'],
            'cancelled_nomail' => ['Forespørselen er avslått, men e-posten til kunden kunne ikke sendes.', 'warning'],
            'already'        => ['Forespørselen var allerede behandlet. Ingenting ble endret.', 'warning'],
            'price'          => ['Prisen er ugyldig. Skriv et beløp, for eksempel 2899 eller 2899,50.', 'error'],
            'failed'         => ['Noe gikk galt, og forespørselen ble ikke endret. Prøv igjen eller bruk RnB.', 'error'],
        ];
        if (isset($messages[$done])) {
            self::notice($messages[$done][0], $messages[$done][1]);
        }

        self::render_summary($quote_id);

        if (!self::is_open_status($status)) {
            if (!isset($messages[$done])) {
                self::notice('Status nå: ' . self::status_label($status) . '. Forespørselen kan ikke behandles herfra lenger.', 'info');
            }
            self::render_decision_log($quote_id);
            self::admin_link($quote_id);
            return;
        }

        $price = (string) get_post_meta($quote_id, '_quote_price', true);
        $currency = (string) get_post_meta($quote_id, 'currency-symbol', true);
        if ($currency === '') {
            $currency = 'kr';
        }

        echo '<div class="tr-tabs">';
        echo '<a class="tr-tab' . ($view === 'approve' ? ' tr-tab-on tr-tab-approve' : '') . '" href="' . esc_url(add_query_arg(self::QUERY_VIEW, 'approve', remove_query_arg(self::QUERY_DONE))) . '">&#10003; Godkjenn</a>';
        echo '<a class="tr-tab' . ($view === 'cancel' ? ' tr-tab-on tr-tab-cancel' : '') . '" href="' . esc_url(add_query_arg(self::QUERY_VIEW, 'cancel', remove_query_arg(self::QUERY_DONE))) . '">&#10005; Avslå</a>';
        echo '</div>';

        $action = esc_url(remove_query_arg(self::QUERY_DONE));

        if ($view === 'approve') {
            echo '<form method="post" action="' . $action . '" class="tr-card">';
            echo '<input type="hidden" name="t_rent_quote_decision" value="approve">';
            echo '<label class="tr-label" for="tr-price">Pris til kunden (' . esc_html($currency) . ')</label>';
            echo '<input class="tr-input" id="tr-price" name="t_rent_quote_price" inputmode="decimal" autocomplete="off" value="' . esc_attr($price) . '">';
            echo '<p class="tr-help">Endre prisen her hvis du vil gi et annet tilbud. Kunden får RnB sin «tilbud godkjent»-e-post med lenke for å bestille.</p>';
            echo '<button class="tr-btn tr-btn-approve" type="submit">Bekreft godkjenning</button>';
            echo '</form>';
        } else {
            echo '<form method="post" action="' . $action . '" class="tr-card">';
            echo '<input type="hidden" name="t_rent_quote_decision" value="cancel">';
            echo '<label class="tr-label" for="tr-note">Begrunnelse (valgfritt)</label>';
            echo '<textarea class="tr-input" id="tr-note" name="t_rent_quote_note" rows="5" maxlength="' . esc_attr((string) self::NOTE_MAX_LENGTH) . '" placeholder="F.eks. Maskinen er dessverre utleid denne dagen. Vi har ledig fra fredag."></textarea>';
            echo '<label class="tr-check"><input type="checkbox" name="t_rent_quote_notify_note" value="1" checked> Send begrunnelsen til kunden</label>';
            echo '<p class="tr-help">Kunden får beskjed om at forespørselen er avslått. Uten haken lagres begrunnelsen bare internt på forespørselen.</p>';
            echo '<button class="tr-btn tr-btn-cancel" type="submit">Bekreft avslag</button>';
            echo '</form>';
        }

        self::admin_link($quote_id);
    }

    private static function render_summary($quote_id)
    {
        $data = self::quote_data($quote_id);
        $rows = [];

        if ($data['product'] !== '') {
            $rows['Utstyr'] = esc_html($data['product']);
        }
        if ($data['pickup'] !== '') {
            $rows['Henting'] = esc_html($data['pickup']);
        }
        if ($data['return'] !== '') {
            $rows['Innlevering'] = esc_html($data['return']);
        }
        if ($data['customer'] !== '') {
            $rows['Kunde'] = esc_html($data['customer']);
        }
        if ($data['phone'] !== '') {
            $rows['Telefon'] = '<a href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $data['phone'])) . '">' . esc_html($data['phone']) . '</a>';
        }
        if ($data['email'] !== '') {
            $rows['E-post'] = '<a href="mailto:' . esc_attr($data['email']) . '">' . esc_html($data['email']) . '</a>';
        }
        if ($data['price'] !== '') {
            $rows['Pris'] = function_exists('wc_price')
                ? wp_kses_post(wc_price((float) $data['price']))
                : esc_html($data['price']);
        }
        $rows['Status'] = esc_html(self::status_label((string) get_post_status($quote_id)));

        echo '<section class="tr-card"><dl class="tr-dl">';
        foreach ($rows as $label => $value) {
            echo '<dt>' . esc_html($label) . '</dt><dd>' . $value . '</dd>';
        }
        echo '</dl>';
        if ($data['message'] !== '') {
            echo '<div class="tr-message"><div class="tr-label">Melding fra kunden</div>' . nl2br(esc_html($data['message'])) . '</div>';
        }
        echo '</section>';
    }

    private static function render_decision_log($quote_id)
    {
        $decision = get_post_meta($quote_id, self::DECISION_META, true);
        if (!is_array($decision) || empty($decision['action'])) {
            return;
        }

        $label = $decision['action'] === 'approve' ? 'Godkjent' : 'Avslått';
        $when = !empty($decision['at']) ? wp_date('d.m.Y H:i', (int) $decision['at']) : '';
        echo '<section class="tr-card"><div class="tr-label">Behandlet via e-post</div>';
        echo '<p style="margin:4px 0">' . esc_html(trim($label . ' ' . $when)) . '</p>';
        if (!empty($decision['note'])) {
            echo '<p style="margin:4px 0;color:#4b5563">' . nl2br(esc_html($decision['note'])) . '</p>';
        }
        echo '</section>';
    }

    private static function render_document($title, callable $body)
    {
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));

        echo '<!doctype html><html lang="no"><head>';
        echo '<meta charset="' . esc_attr(get_bloginfo('charset')) . '">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<meta name="robots" content="noindex,nofollow,noarchive">';
        echo '<meta name="referrer" content="no-referrer">';
        echo '<title>' . esc_html($title) . ' – T-Rent</title>';
        echo '<style>';
        echo 'body{margin:0;background:#f3f4f6;color:#111827;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Arial,sans-serif;font-size:16px}';
        echo 'main{max-width:560px;margin:0 auto;padding:20px 14px 48px}';
        echo '.tr-kicker{font-size:13px;font-weight:700;letter-spacing:.08em;color:#6b7280}';
        echo 'h1{font-size:26px;line-height:1.2;margin:4px 0 16px}';
        echo '.tr-card{background:#fff;border-radius:10px;box-shadow:0 1px 2px rgba(0,0,0,.06);padding:16px;margin:0 0 14px}';
        echo '.tr-dl{display:grid;grid-template-columns:auto 1fr;gap:8px 14px;margin:0}.tr-dl dt{color:#6b7280}.tr-dl dd{margin:0;font-weight:600;word-break:break-word}';
        echo '.tr-dl a{color:#1d4ed8;text-decoration:none}';
        echo '.tr-message{margin-top:14px;padding-top:12px;border-top:1px solid #e5e7eb;color:#374151}';
        echo '.tr-label{display:block;font-size:14px;font-weight:700;color:#374151;margin:0 0 6px}';
        echo '.tr-input{box-sizing:border-box;width:100%;border:1px solid #d1d5db;border-radius:8px;padding:12px;font:inherit;font-size:17px}';
        echo '.tr-help{color:#6b7280;font-size:14px;margin:10px 0 14px}';
        echo '.tr-check{display:flex;gap:8px;align-items:center;margin:12px 0 0;font-size:15px}';
        echo '.tr-btn{display:block;width:100%;border:0;border-radius:8px;color:#fff;cursor:pointer;font:inherit;font-size:17px;font-weight:700;padding:15px}';
        echo '.tr-btn-approve{background:#15803d}.tr-btn-cancel{background:#b91c1c}.tr-btn[disabled]{opacity:.6}';
        echo '.tr-tabs{display:grid;grid-template-columns:1fr 1fr;gap:8px;background:#e5e7eb;border-radius:10px;padding:4px;margin:0 0 14px}';
        echo '.tr-tab{display:block;border-radius:7px;color:#4b5563;font-weight:700;padding:11px 10px;text-align:center;text-decoration:none}';
        echo '.tr-tab-on{background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.08)}.tr-tab-approve{color:#15803d}.tr-tab-cancel{color:#b91c1c}';
        echo '.tr-notice{border-radius:8px;padding:12px 14px;margin:0 0 14px;font-weight:600}';
        echo '.tr-notice-success{background:#dcfce7;color:#14532d}.tr-notice-error{background:#fee2e2;color:#7f1d1d}';
        echo '.tr-notice-warning{background:#fef3c7;color:#78350f}.tr-notice-info{background:#e0e7ff;color:#1e3a8a}';
        echo '.tr-admin{display:block;text-align:center;color:#1d4ed8;font-size:14px;text-decoration:none;margin-top:18px}';
        echo '</style></head><body><main>';
        echo '<div class="tr-kicker">T-RENT · FORESPØRSEL</div>';
        echo '<h1>' . esc_html($title) . '</h1>';
        $body();
        echo '<script>document.querySelectorAll("form").forEach(function(f){f.addEventListener("submit",function(){var b=f.querySelector("button");if(b){b.disabled=true;b.textContent="Lagrer …";}});});</script>';
        echo '</main></body></html>';
    }

    private static function notice($message, $type)
    {
        echo '<div class="tr-notice tr-notice-' . esc_attr($type) . '">' . esc_html($message) . '</div>';
    }

    private static function admin_link($quote_id)
    {
        $url = admin_url('post.php?post=' . absint($quote_id) . '&action=edit');
        echo '<a class="tr-admin" href="' . esc_url($url) . '">Åpne forespørselen i RnB (krever innlogging)</a>';
    }

    /* ------------------------------------------------------------------
     * Decisions
     * ------------------------------------------------------------------ */

    /**
     * @return string Result code shown on the page after the redirect.
     */
    private static function handle_post($quote_id)
    {
        $decision = sanitize_key(wp_unslash($_POST['t_rent_quote_decision']));
        if (!in_array($decision, ['approve', 'cancel'], true)) {
            return 'failed';
        }

        // Serialise concurrent submits (double tap, two devices).
        $lock = 't_rent_quote_lock_' . $quote_id;
        if (get_transient($lock)) {
            return 'already';
        }
        set_transient($lock, 1, 30);

        try {
            clean_post_cache($quote_id);
            if (!self::is_open_status((string) get_post_status($quote_id))) {
                return 'already';
            }

            if ($decision === 'approve') {
                return self::approve($quote_id);
            }

            return self::cancel($quote_id);
        } finally {
            delete_transient($lock);
        }
    }

    private static function approve($quote_id)
    {
        if (isset($_POST['t_rent_quote_price']) && is_scalar($_POST['t_rent_quote_price'])) {
            $raw_price = trim((string) wp_unslash($_POST['t_rent_quote_price']));
            $current = (string) get_post_meta($quote_id, '_quote_price', true);

            if ($raw_price !== $current) {
                $price = self::normalize_price($raw_price);
                if ($price === null) {
                    return 'price';
                }
                update_post_meta($quote_id, '_quote_price', $price);
            }
        }

        if (!self::set_status($quote_id, 'quote-accepted')) {
            return 'failed';
        }

        self::log_decision($quote_id, 'approve', '', true);

        $sent = self::send_rnb_email($quote_id, 'quote_accepted_notify_customer', __('Congratulations! Your quote request has been accepted', 'redq-rental'));

        return $sent ? 'approved' : 'approved_nomail';
    }

    private static function cancel($quote_id)
    {
        $note = isset($_POST['t_rent_quote_note']) && is_scalar($_POST['t_rent_quote_note'])
            ? sanitize_textarea_field(wp_unslash($_POST['t_rent_quote_note']))
            : '';
        if (function_exists('mb_substr')) {
            $note = mb_substr($note, 0, self::NOTE_MAX_LENGTH);
        } else {
            $note = substr($note, 0, self::NOTE_MAX_LENGTH);
        }
        $share_note = $note !== '' && !empty($_POST['t_rent_quote_notify_note']);

        if (!self::set_status($quote_id, 'quote-cancelled')) {
            return 'failed';
        }

        self::log_decision($quote_id, 'cancel', $note, $share_note);

        $subject = __('Your quote request status has been updated', 'redq-rental');
        if ($share_note) {
            self::add_quote_message($quote_id, $note);
            $sent = self::send_rnb_email($quote_id, 'owner_reply_message', $subject, $note);
        } else {
            $sent = self::send_rnb_email($quote_id, 'quote_status_update_notify_customer', $subject);
        }

        return $sent ? 'cancelled' : 'cancelled_nomail';
    }

    private static function set_status($quote_id, $status)
    {
        $result = wp_update_post([
            'ID'          => $quote_id,
            'post_status' => $status,
        ], true);

        if (is_wp_error($result) || !$result) {
            return false;
        }

        clean_post_cache($quote_id);

        return get_post_status($quote_id) === $status;
    }

    private static function normalize_price($raw)
    {
        $value = str_replace([' ', "\xc2\xa0", 'kr', 'NOK'], '', $raw);
        if (strpos($value, ',') !== false && strpos($value, '.') !== false) {
            $value = str_replace('.', '', $value);
        }
        $value = str_replace(',', '.', $value);

        if ($value === '' || !is_numeric($value) || (float) $value < 0) {
            return null;
        }

        return function_exists('wc_format_decimal') ? wc_format_decimal($value) : (string) (float) $value;
    }

    private static function log_decision($quote_id, $action, $note, $note_shared)
    {
        update_post_meta($quote_id, self::DECISION_META, [
            'action'      => $action,
            'at'          => time(),
            'note'        => $note,
            'note_shared' => (bool) $note_shared,
            'via'         => 'email',
        ]);
    }

    /**
     * Adds the reason to the quote's message thread, the same place where
     * replies written in RnB's quote screen are stored, so it is visible to
     * the customer under My account and to the owner in wp-admin.
     */
    private static function add_quote_message($quote_id, $message)
    {
        $profile = self::owner_profile();
        $user = $profile['email'] !== '' ? get_user_by('email', $profile['email']) : false;

        wp_insert_comment([
            'comment_post_ID'      => $quote_id,
            'comment_author'       => $user ? $user->user_nicename : $profile['name'],
            'comment_author_email' => $profile['email'],
            'comment_author_url'   => '',
            'comment_content'      => $message,
            'comment_type'         => 'quote_message',
            'comment_parent'       => 0,
            'user_id'              => $user ? (int) $user->ID : 0,
            'comment_author_IP'    => '',
            'comment_agent'        => 'T-Rent e-posthandling',
            'comment_date'         => current_time('mysql'),
            'comment_approved'     => 1,
        ]);
    }

    private static function owner_profile()
    {
        $profile = function_exists('rnb_get_quote_admin_profile') ? rnb_get_quote_admin_profile() : [];

        return [
            'name'  => !empty($profile['name']) ? (string) $profile['name'] : wp_specialchars_decode(get_option('blogname'), ENT_QUOTES),
            'email' => !empty($profile['email']) ? (string) $profile['email'] : (string) get_option('admin_email'),
        ];
    }

    /**
     * Sends the customer one of RnB's own quote emails, so the customer gets
     * exactly the same email as when the quote is handled in wp-admin.
     */
    private static function send_rnb_email($quote_id, $method, $subject, $reply_message = '')
    {
        if (!class_exists('\\REDQ_RnB\\Email') || !method_exists('\\REDQ_RnB\\Email', $method)) {
            return false;
        }

        $to = self::customer_email($quote_id);
        if ($to === '') {
            return false;
        }

        $profile = self::owner_profile();
        $failed = false;
        $listener = static function () use (&$failed) {
            $failed = true;
        };
        add_action('wp_mail_failed', $listener);

        try {
            $email = new \REDQ_RnB\Email();
            $email->{$method}($to, $subject, $profile['email'], $profile['name'], [
                'quote_id'      => $quote_id,
                'reply_message' => $reply_message,
            ]);
        } catch (\Throwable $error) {
            $failed = true;
        }

        remove_action('wp_mail_failed', $listener);

        return !$failed;
    }

    private static function customer_email($quote_id)
    {
        $email = '';
        if (function_exists('rnb_get_quote_customer_email')) {
            try {
                $email = (string) rnb_get_quote_customer_email($quote_id);
            } catch (\Throwable $error) {
                $email = '';
            }
        }

        if (!is_email($email)) {
            $author = (int) get_post_field('post_author', $quote_id);
            $email = $author > 0 ? (string) get_the_author_meta('user_email', $author) : '';
        }

        return is_email($email) ? $email : '';
    }

    /* ------------------------------------------------------------------
     * Quote data
     * ------------------------------------------------------------------ */

    private static function quote_data($quote_id)
    {
        $data = [
            'product'  => '',
            'pickup'   => '',
            'return'   => '',
            'customer' => '',
            'phone'    => '',
            'email'    => '',
            'price'    => (string) get_post_meta($quote_id, '_quote_price', true),
            'message'  => '',
        ];

        $meta = json_decode((string) get_post_meta($quote_id, 'order_quote_meta', true), true);
        $fields = [];
        $forms = [];
        if (is_array($meta)) {
            foreach ($meta as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                if (isset($entry['forms']) && is_array($entry['forms'])) {
                    $forms = $entry['forms'];
                } elseif (isset($entry['name']) && isset($entry['value']) && is_scalar($entry['value'])) {
                    $fields[(string) $entry['name']] = (string) $entry['value'];
                }
            }
        }

        $product_id = isset($fields['add-to-cart']) ? absint($fields['add-to-cart']) : absint(get_post_meta($quote_id, 'add-to-cart', true));
        if ($product_id > 0) {
            $data['product'] = wp_strip_all_tags(get_the_title($product_id));
        }

        $data['pickup'] = trim((isset($fields['pickup_date']) ? $fields['pickup_date'] : '') . ' ' . (isset($fields['pickup_time']) ? $fields['pickup_time'] : ''));
        $data['return'] = trim((isset($fields['dropoff_date']) ? $fields['dropoff_date'] : '') . ' ' . (isset($fields['dropoff_time']) ? $fields['dropoff_time'] : ''));

        $first = isset($forms['quote_first_name']) && is_scalar($forms['quote_first_name']) ? (string) $forms['quote_first_name'] : '';
        $last = isset($forms['quote_last_name']) && is_scalar($forms['quote_last_name']) ? (string) $forms['quote_last_name'] : '';
        $data['customer'] = trim($first . ' ' . $last);
        $data['phone'] = isset($forms['quote_phone']) && is_scalar($forms['quote_phone']) ? trim((string) $forms['quote_phone']) : '';
        $data['email'] = isset($forms['quote_email']) && is_scalar($forms['quote_email']) ? trim((string) $forms['quote_email']) : '';
        if (isset($forms['quote_message']) && is_scalar($forms['quote_message'])) {
            $data['message'] = trim((string) $forms['quote_message']);
        }

        if ($data['message'] === '') {
            $data['message'] = self::first_customer_message($quote_id);
        }

        return $data;
    }

    private static function first_customer_message($quote_id)
    {
        // RnB hides quote messages from normal comment queries with this filter.
        $had_filter = has_filter('comments_clauses', 'exclude_request_quote_comments_clauses');
        if ($had_filter !== false) {
            remove_filter('comments_clauses', 'exclude_request_quote_comments_clauses', $had_filter);
        }

        $comments = get_comments([
            'post_id' => $quote_id,
            'type'    => 'quote_message',
            'orderby' => 'comment_ID',
            'order'   => 'ASC',
            'number'  => 1,
            'status'  => 'approve',
        ]);

        if ($had_filter !== false) {
            add_filter('comments_clauses', 'exclude_request_quote_comments_clauses', $had_filter);
        }

        return !empty($comments) ? trim((string) $comments[0]->comment_content) : '';
    }

    private static function is_open_status($status)
    {
        return in_array((string) $status, self::OPEN_STATUSES, true);
    }

    private static function status_label($status)
    {
        $labels = [
            'quote-pending'    => 'Venter',
            'quote-processing' => 'Under behandling',
            'quote-on-hold'    => 'På vent',
            'quote-accepted'   => 'Godkjent',
            'quote-completed'  => 'Fullført',
            'quote-cancelled'  => 'Avslått',
            'trash'            => 'Slettet',
        ];

        return isset($labels[$status]) ? $labels[$status] : $status;
    }

    /* ------------------------------------------------------------------
     * wp-admin
     * ------------------------------------------------------------------ */

    public static function register_meta_box()
    {
        add_meta_box(
            't-rent-quote-email-decision',
            'Behandlet via e-post',
            [__CLASS__, 'render_meta_box'],
            'request_quote',
            'side',
            'default'
        );
    }

    public static function render_meta_box($post)
    {
        $decision = get_post_meta($post->ID, self::DECISION_META, true);
        if (!is_array($decision) || empty($decision['action'])) {
            echo '<p>Ikke behandlet via e-postknappene.</p>';
            return;
        }

        $label = $decision['action'] === 'approve' ? 'Godkjent' : 'Avslått';
        echo '<p><strong>' . esc_html($label) . '</strong>';
        if (!empty($decision['at'])) {
            echo ' ' . esc_html(wp_date('d.m.Y H:i', (int) $decision['at']));
        }
        echo '</p>';

        if (!empty($decision['note'])) {
            echo '<p>' . nl2br(esc_html($decision['note'])) . '</p>';
            echo '<p><em>' . (!empty($decision['note_shared']) ? 'Sendt til kunden.' : 'Kun internt notat.') . '</em></p>';
        }
    }
}
