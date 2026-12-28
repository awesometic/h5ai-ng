<?php

class Api {
    private $context;
    private $request;
    private $setup;

    public function __construct($context) {
        $this->context = $context;
        $this->request = $context->get_request();
        $this->setup = $context->get_setup();
    }

    public function apply() {
        $action = $this->request->query('action');
        $supported = ['download', 'get', 'login', 'logout', 'update', 'versions'];
        Util::json_fail(Util::ERR_UNSUPPORTED, 'unsupported action', !in_array($action, $supported));

        $methodname = 'on_' . $action;
        $this->$methodname();
    }

    private function on_download() {
        Util::json_fail(Util::ERR_DISABLED, 'download disabled', !$this->context->query_option('download.enabled', false));

        $as = $this->request->query('as');
        $type = $this->request->query('type');
        $base_href = $this->request->query('baseHref');
        $hrefs = $this->request->query('hrefs', '');

        $archive = new Archive($this->context);

        set_time_limit(0);
        session_write_close();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $as . '"');
        header('Connection: close');
        $ok = $archive->output($type, $base_href, $hrefs);

        // nothing was sent, so show the error instead of saving it as the package
        if (!$ok) {
            header_remove('Content-Disposition');
        }
        Util::json_fail(Util::ERR_FAILED, 'packaging failed', !$ok);
        exit;
    }

    private function on_get() {
        $response = [];

        foreach (['langs', 'options', 'types'] as $name) {
            if ($this->request->query_boolean($name, false)) {
                $methodname = 'get_' . $name;
                $response[$name] = $this->context->$methodname();
            }
        }

        if ($this->request->query_boolean('setup', false)) {
            $response['setup'] = $this->setup->to_jsono($this->context->is_admin());
        }

        if ($this->request->query_boolean('theme', false)) {
            $theme = new Theme($this->context);
            $response['theme'] = $theme->get_icons();
        }

        if ($this->request->query_boolean('appearance', false)) {
            header('Cache-Control: private, no-store');
            $params = $this->request->query();
            $appearance = array_key_exists('appearanceId', $params)
                ? Appearance::for_id($this->context, $params['appearanceId'])
                : Appearance::for_request($this->context);
            $response['appearance'] = $appearance->get_icons() + [
                'choices' => $appearance->get_choices(),
                'cookieName' => $appearance->get_cookie_name()
            ];
        }

        if ($this->request->query('items', false)) {
            $href = $this->request->query('items.href');
            $what = $this->request->query_numeric('items.what');
            $response['items'] = $this->context->get_items($href, $what);
        }

        if ($this->request->query('custom', false)) {
            Util::json_fail(Util::ERR_DISABLED, 'custom disabled', !$this->context->query_option('custom.enabled', false));
            $href = $this->request->query('custom');
            $custom = new Custom($this->context);
            $response['custom'] = $custom->get_customizations($href);
        }

        if ($this->request->query('l10n', false)) {
            Util::json_fail(Util::ERR_DISABLED, 'l10n disabled', !$this->context->query_option('l10n.enabled', false));
            $iso_codes = $this->request->query_array('l10n');
            $iso_codes = array_filter($iso_codes);
            $response['l10n'] = $this->context->get_l10n($iso_codes);
        }

        if ($this->request->query('search', false)) {
            Util::json_fail(Util::ERR_DISABLED, 'search disabled', !$this->context->query_option('search.enabled', false));
            $href = $this->request->query('search.href');
            $pattern = $this->request->query('search.pattern');
            $ignorecase = $this->request->query_boolean('search.ignorecase', false);
            $search = new Search($this->context);
            $response['search'] = $search->get_items($href, $pattern, $ignorecase);
        }

        if ($this->request->query('thumbs', false)) {
            Util::json_fail(Util::ERR_DISABLED, 'thumbnails disabled', !$this->context->query_option('thumbnails.enabled', false));
            Util::json_fail(Util::ERR_UNSUPPORTED, 'thumbnails not supported', !$this->setup->get('HAS_PHP_JPEG'));
            $thumbs = $this->request->query_array('thumbs');
            $response['thumbs'] = $this->context->get_thumbs($thumbs);
        }

        Util::json_exit($response);
    }

    private function on_login() {
        $pass = $this->request->query('pass');
        Util::json_exit(['asAdmin' => $this->context->login_admin($pass)]);
    }

    private function on_logout() {
        Util::json_exit(['asAdmin' => $this->context->logout_admin()]);
    }

    private function on_versions() {
        $update = $this->get_update();
        session_write_close();

        $response = ['installed' => H5AI_VERSION, 'problems' => $this->get_update_problems($update)];
        foreach (['release', 'commit'] as $channel) {
            $found = $update->find($channel);
            $response[$channel] = $found === null ? null : [
                'version' => $found['version'],
                'older' => Update::is_older($found['version'], H5AI_VERSION)
            ];
        }
        Util::json_exit($response);
    }

    private function on_update() {
        $update = $this->get_update();

        // asked again, so that no other site can start an update through the admin's session
        $pass = $this->request->query('pass');
        Util::json_fail(Util::ERR_FAILED, 'wrong password', !is_string($pass) || !$this->context->is_password($pass));
        $channel = $this->request->query('channel');
        Util::json_fail(Util::ERR_ILLIGAL_PARAM, 'unknown channel', !in_array($channel, ['release', 'commit'], true));
        $problems = $this->get_update_problems($update);
        Util::json_fail(Util::ERR_FAILED, implode(' ', $problems), count($problems) > 0);

        session_write_close();
        set_time_limit(0);
        ignore_user_abort(true);
        try {
            Util::json_exit(['version' => $update->install($channel)]);
        } catch (Exception $e) {
            Util::json_fail(Util::ERR_FAILED, $e->getMessage());
        }
    }

    // for a logged-in admin of an installation that turned updating on
    private function get_update() {
        $enabled = $this->context->query_option('update.enabled', false) && $this->context->is_admin();
        Util::json_fail(Util::ERR_DISABLED, 'update disabled', !$enabled);

        $repo = $this->context->query_option('update.repo', 'awesometic/h5ai-ng');
        return new Update($this->context->get_setup()->get('H5AI_PATH'), $repo);
    }

    private function get_update_problems($update) {
        $problems = $update->get_problems();
        if (!$this->context->query_option('hasCustomPasshash', false)) {
            array_unshift($problems, 'Set your own password first: passhash in options.json.');
        }
        return $problems;
    }
}
