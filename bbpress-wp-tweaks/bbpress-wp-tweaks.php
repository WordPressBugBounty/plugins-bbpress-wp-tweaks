<?php
/*
 * *************************************************************************

  Plugin Name:       bbPress WP Tweaks
  Plugin URI:        https://veppa.com/bbpress-wp-tweaks/
  Description:       Adds bbPress forum specific sidebar, wrapper, widgets, user columns, login links and other tweaks.
  Version:           1.5.3
  Requires at least: 4.7
  Requires PHP:      5.6
  Author:            veppa
  Author URI:        https://veppa.com/
  Text Domain:       bbpress-wp-tweaks
  Domain Path:       /languages
  License:           GPL2

 * *************************************************************************

  Copyright (C) 2012 veppa

  This program is free software: you can redistribute it and/or modify
  it under the terms of the GNU General Public License as published by
  the Free Software Foundation, either version 2 of the License, or
  (at your option) any later version.

  This program is distributed in the hope that it will be useful,
  but WITHOUT ANY WARRANTY; without even the implied warranty of
  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
  GNU General Public License for more details.

  You should have received a copy of the GNU General Public License
  along with this program.  If not, see <http://www.gnu.org/licenses/>.

 * ************************************************************************ */

// Exit if accessed directly
if (!defined('ABSPATH'))
{
    exit;
}


if (!class_exists('BbpressWpTweaks'))
{

    class BbpressWpTweaks
    {

        const VERSION = '1.5.3';
        const ID = 'bbpress-wp-tweaks';
        const KEY_LAST_LOGIN = 'bbpress-wp-tweaks_last_login';

        public static $instance;
        public $sidebar_id = 'sidebar-bbpress';
        public $bbp_templates = array('index.php', 'page.php', 'single.php');
        public $bbp_templates_extra = array('index.php', 'page.php', 'single.php', 'home.php', 'front-page.php', 'archive.php', 'bbpress.php');
        public $default_login_btn_template;
        private static $is_bbp;
        private static $is_block_theme;
        private static $css_users_widget = '<style type="text/css" id="bbpress-wp-tweaks-users">/* users widget with count */.bbwptw-users-count{font-size: 90%; opacity: .8; margin-left: 10px; margin-inline-start: 10px;}</style>';
        private static $css_forum_description = '<style type="text/css" id="bbpress-wp-tweaks-desription">/* forum description or topic added */.bbwptw-description,.bbwptw-topic{	clear: both;float: none;margin: 1rem 0;}</style>';

        /**
         * Holds the values to be used in the fields callbacks
         */
        private static $options;

        // Class initialization
        function __construct()
        {
            if (!function_exists('add_action'))
            {
                return;
            }
            // Load up the localization file if we're using WordPress in a different language
            // Place it in this plugin's "languages" folder and name it "car-[value in wp-config].mo"
            load_plugin_textdomain('bbpress-wp-tweaks', false, '/bbpress-wp-tweaks/languages');

            // add menu and link to settings
            add_action('admin_menu', array($this, 'AddAdminMenu'));
            add_filter('plugin_action_links', array($this, 'filter_plugin_actions'), 10, 2);

            // check if we have bbpress activated
            if (!$this->is_bbp_active())
            {
                return;
            }

            // add sidebar
            add_action('wp_head', array($this, 'action_set_customizer_sidebar'));
            add_action('widgets_init', array($this, 'action_register_sidebar'));

            add_filter('sidebars_widgets', array($this, 'filter_sidebars_widgets'));
            add_filter('is_active_sidebar', array($this, 'filter_is_active_sidebar'), 10, 2);

            // display selected forum wrapper
            if (function_exists('bbp_get_query_template'))
            {
                // this is fix to work in bbpress vrestion >= 2.1
                add_filter('bbp_get_bbpress_template', array($this, 'filter_bbp_get_theme_compat_templates'));
            }
            else
            {
                // this will work in bbpress version 2
                add_filter('bbp_get_theme_compat_templates', array($this, 'filter_bbp_get_theme_compat_templates'));
            }


            // define defaults
            $this->default_login_btn_template = '<p><a class="button" href="{login_url}">{login_text}</a> / <a class="button" href="{register_url}">{register_text}</a></p>';

            $this->do_tweaks();
        }

        function _description()
        {
            _e('Adds bbPress forum specific sidebar, wrapper, widgets, user columns, login links and other tweaks.', 'bbpress-wp-tweaks');
        }

        public static function instance()
        {
            if (!isset(self::$instance))
            {
                self::$instance = new self;
            }
            return self::$instance;
        }

        /**
         * Add (Users widget) inline CSS once to front end. Added when users widget used.
         *
         * @return string
         */
        public static function css_once_users_widget()
        {
            $return = self::$css_users_widget;
            self::$css_users_widget = '';
            return $return;
        }

        /**
         * Add (description) inline CSS once to front end. Added when forum description shown on topic and reply pages.
         *
         * @return string
         */
        public static function css_once_forum_description()
        {
            $return = self::$css_forum_description;
            self::$css_forum_description = '';
            return $return;
        }

        /**
         * Update database values for this plugin if upgrading from version 1.3.1
         * if not upgrading then no need to set defaults. default values will be used without saving when requested by plugin
         */
        function update_plugin_DB()
        {
            // Move "default_wrapper_file" option to "bbpress-wp-tweaks['wrapper']" if it has old stored value in DB
            $old_default_wrapper_file = get_option('default_wrapper_file');
            if (!empty($old_default_wrapper_file))
            {
                // also set other defaults here
                $arr_defaults = array(
                    'wrapper'                  => (string) $old_default_wrapper_file,
                    'wrapper_custom'           => '',
                    'font_size'                => '',
                    'sidebar_action'           => 'replace',
                    'sidebar_target'           => $this->get_option_sidebar_target(),
                    'login_btn_show'           => 1,
                    'login_btn_template'       => $this->default_login_btn_template,
                    'show_description'         => '',
                    'show_description_parents' => '',
                    'show_description_topic'   => '',
                    'show_description_reply'   => '',
                    'author_redirect'          => 1,
                    'user_columns'             => 1,
                    'widget_login'             => 1,
                    'widget_users'             => 1
                );

                // Save defaults with old wrapper file
                update_option(self::ID, $arr_defaults);

                // delete old option
                delete_option('default_wrapper_file');
            }



            /* version related updates */
            $version = self::VERSION;

            $db_version = (string) self::get_option('version', '0');

            if (version_compare($db_version, $version, '<'))
            {
                if (version_compare($db_version, '1.5.1', '<'))
                {
                    // delete old 'last_login' custom field for all users from usermeta table. 
                    // because it is too common for meta key
                    delete_metadata('user', 0, 'last_login', '', true);
                }
                self::update_option('version', $version);
            }
        }

        /**
         * Perform tweaks based on plugin settings
         */
        function do_tweaks()
        {

            add_action('admin_enqueue_scripts', array($this, 'callback_for_setting_up_scripts'));
            // add_action('wp_enqueue_scripts', array($this, 'callback_for_setting_up_scripts'));

            /* define actions if selected in settings */
            if (self::get_option('login_btn_show', 1))
            {
                // bbp_template_after_single_topic
                add_action('bbp_template_after_single_topic', array($this, 'action_display_login_buttons'));
                add_action('bbp_template_after_single_forum', array($this, 'action_display_login_buttons'));
            }

            if (self::get_option('show_description_parents'))
            {
                //filter to add description after forums titles on forum index
                add_action('bbp_template_before_single_forum', array($this, 'action_show_description_parents'));
            }
            if (self::get_option('show_description'))
            {
                //filter to add description after forums titles on forum index
                add_action('bbp_template_before_single_forum', array($this, 'action_show_description'));
            }



            if (self::get_option('show_description_topic'))
            {
                //filter to add description after forums titles on forum index
                add_action('bbp_template_before_single_topic', array($this, 'action_show_description_topic'));
            }

            if (self::get_option('show_description_reply'))
            {
                //filter to add description after forums titles on forum index
                add_action('bbp_template_before_single_reply', array($this, 'action_show_description_reply'));
            }


            if (self::get_option('author_redirect', 1))
            {
                add_action('template_redirect', array($this, 'action_author_redirect'));
            }


            // setup admin side user columns with sorting
            if (self::get_option('user_columns', 1))
            {
                // ADMIN COLUMN - HEADERS
                add_filter('manage_users_columns', array($this, 'user_columns_add'));

                // ADMIN COLUMN - CONTENT
                add_filter('manage_users_custom_column', array($this, 'user_columns_manage'), 10, 3);

                // ADMIN COLUMN - SORTING - MAKE HEADERS SORTABLE	 * https://gist.github.com/906872
                add_filter("manage_users_sortable_columns", array($this, 'user_columns_sort'));

                // Perform sort action using related meta values
                add_action('pre_user_query', array($this, 'user_columns_sort_action'));
            }


            // add widgets
            if (self::get_option('widget_login', 1))
            {
                add_action('widgets_init', array('BbpressWpTweaks_Login_Links_Widget', 'register_widget'));
            }

            if (self::get_option('widget_users', 1))
            {
                // Register classic widget on widgets_init (existing behavior).
                add_action('widgets_init', array('BbpressWpTweaks_Users', 'register_widget'));

                // Register block on init so it is available in Block Themes, Site Editor, and Post Editor (WP 5.0+).
                add_action('init', array('BbpressWpTweaks_Users_Block', 'register_block'));
            }

            // fix forum font size
            $font_size = self::get_option('font_size');
            if (!empty($font_size))
            {
                add_action('wp_enqueue_scripts', array($this, 'action_custom_css_font_size'));
            }

            // track last activity time
            //add_action('plugins_loaded', array($this, 'action_last_activity'));
            $this->action_lastlogin();
        }

        /**
         * Update active user lastlogin time if it is older than 15 minutes
         */
        function action_lastlogin()
        {
            if (is_user_logged_in())
            {
                $timeframe_minut = 15;
                $time = time();

                $user_id = get_current_user_id();

                if ($user_id)
                {
                    $last_login = (int) get_user_meta($user_id, BbpressWpTweaks::KEY_LAST_LOGIN, true);
                    if ($last_login < $time - ($timeframe_minut * MINUTE_IN_SECONDS))
                    {
                        // update value
                        update_user_meta($user_id, BbpressWpTweaks::KEY_LAST_LOGIN, $time);
                    }
                }
            }
        }

        /**
         * Display last login time
         *
         */
        function lastlogin($user_id)
        {
            $user_id = (int) $user_id;
            if ($user_id > 0)
            {
                $last_login = get_user_meta($user_id, BbpressWpTweaks::KEY_LAST_LOGIN, true);
                if (!empty($last_login) && is_numeric($last_login))
                {
                    $last_login = abs((int) $last_login);
                    if ($last_login > 0)
                    {
                        $the_login_date = human_time_diff($last_login);
                        return sprintf(__('%s ago', 'bbpress-wp-tweaks'), $the_login_date);
                    }
                }
            }

            return '';
        }

        function user_columns_add($columns)
        {
            if (!is_array($columns))
            {
                $columns = array();
            }
            $columns['topic'] = __('Topics', 'bbpress-wp-tweaks');
            $columns['reply'] = __('Replies', 'bbpress-wp-tweaks');
            $columns['reg_date'] = __('Registration date', 'bbpress-wp-tweaks');
            $columns['login_date'] = __('Last active date', 'bbpress-wp-tweaks');
            return $columns;
        }

        function user_columns_manage($val, $column_name, $id)
        {
            //echo '[$column_name:'.$column_name.',$id:'.$id.']';
            //global $post;
            $id = (int) $id;
            switch ($column_name)
            {
                case 'topic':
                    //$num = count_user_posts($id, 'topic', true);
                    $num = function_exists('bbp_get_user_topic_count') ? bbp_get_user_topic_count($id, true) : 0;
                    if ($num)
                    {
                        return '<a href="' . esc_url(bbp_get_user_topics_created_url($id)) . '">' . esc_html($num) . '</a>';
                    }
                    break;
                case 'reply':
                    //$num = count_user_posts($id, 'reply', true);
                    $num = function_exists('bbp_get_user_reply_count') ? bbp_get_user_reply_count($id, true) : 0;
                    if ($num)
                    {
                        return '<a href="' . esc_url(bbp_get_user_replies_created_url($id)) . '">' . esc_html($num) . '</a>';
                    }
                    break;
                case 'reg_date':
                    //return date('Y-m-d H:i:s', strtotime(get_userdata($id)->user_registered));
                    $userdata = get_userdata($id);
                    if ($userdata && !empty($userdata->user_registered))
                    {
                        return esc_html(get_date_from_gmt($userdata->user_registered));
                    }
                    break;
                case 'login_date':
                    $login_date = $this->lastlogin($id);
                    if (!empty($login_date))
                    {
                        return esc_html($login_date);
                    }
                    break;
                default:
                    break;
            } // end switch

            return $val;
        }

        function user_columns_sort($columns)
        {

            $custom = array(
                'topic'      => '_bbp_topic_count',
                'reply'      => '_bbp_reply_count',
                'reg_date'   => 'user_registered',
                'login_date' => BbpressWpTweaks::KEY_LAST_LOGIN
            );
            return wp_parse_args($custom, is_array($columns) ? $columns : array());
            /* or this way
              $columns['concertdate'] = 'concertdate';
              $columns['city'] = 'city';
              return $columns;
             */
        }

        function user_columns_sort_action($userquery)
        {
            global $wpdb;

            if (empty($userquery) || !isset($userquery->query_vars))
            {
                return;
            }

            $orderby = isset($userquery->query_vars['orderby']) ? $userquery->query_vars['orderby'] : '';
            $order = (isset($userquery->query_vars["order"]) && strtoupper(trim($userquery->query_vars["order"])) === "ASC") ? "ASC " : "DESC ";

            switch ($orderby)
            {
                case '_bbp_topic_count':
                    $userquery->query_from .= " LEFT OUTER JOIN $wpdb->usermeta AS alias ON ($wpdb->users.ID = alias.user_id) "; //note use of alias
                    $userquery->query_where .= " AND alias.meta_key = 'wp__bbp_topic_count' "; //which meta are we sorting with?
                    $userquery->query_orderby = " ORDER BY alias.meta_value +0 " . $order; //set sort order
                    break;
                case '_bbp_reply_count':
                    $userquery->query_from .= " LEFT OUTER JOIN $wpdb->usermeta AS alias ON ($wpdb->users.ID = alias.user_id) "; //note use of alias
                    $userquery->query_where .= " AND alias.meta_key = 'wp__bbp_reply_count' "; //which meta are we sorting with?
                    $userquery->query_orderby = " ORDER BY alias.meta_value +0 " . $order; //set sort order
                    break;
                case BbpressWpTweaks::KEY_LAST_LOGIN:
                    $userquery->query_from .= " LEFT OUTER JOIN $wpdb->usermeta AS alias ON ($wpdb->users.ID = alias.user_id) "; //note use of alias
                    $userquery->query_where .= " AND alias.meta_key = '" . BbpressWpTweaks::KEY_LAST_LOGIN . "' "; //which meta are we sorting with?
                    $userquery->query_orderby = " ORDER BY alias.meta_value " . $order; //set sort order
                    break;
            }
        }

        /**
         * Show forum description
         */
        function action_show_description()
        {
            if (function_exists('bbp_get_forum_id'))
            {
                $this->_action_show_description(bbp_get_forum_id());
            }
        }

        /**
         * Show parent forum descriptions
         */
        function action_show_description_parents()
        {
            // get an array of all the parent pages in order from most distant to closest.
            $parent = $this->_get_post_ancestors_reversed();

            foreach ($parent as $parent_id)
            {
                $this->_action_show_description($parent_id);
            }
        }

        /**
         * Show forum description in topic page
         */
        function action_show_description_topic()
        {
            // get an array of all the parent pages in order from most distant to closest.
            $parent = $this->_get_post_ancestors_reversed();

            foreach ($parent as $parent_id)
            {
                $this->_action_show_description($parent_id);
                if (!self::get_option('show_description_parents'))
                {
                    // show only one parent forum description
                    break;
                }
            }
        }

        /**
         * Show topic name and parent forum description
         */
        function action_show_description_reply()
        {
            // get an array of all the parent pages in order from most distant to closest.
            $parent = $this->_get_post_ancestors_reversed();

            foreach ($parent as $parent_id)
            {
                if (get_post_type($parent_id) === 'topic')
                {
                    // show topic with link to it
                    echo '<div class="bbwptw-topic">'
                    . sprintf(__('View topic: <a href="%1$s">%2$s</a>', 'bbpress-wp-tweaks'), esc_url(get_the_permalink($parent_id)), esc_html(get_the_title($parent_id)))
                    . '</div>'
                    . self::css_once_forum_description();
                }
                else
                {
                    $this->_action_show_description($parent_id);
                    if (!self::get_option('show_description_parents'))
                    {
                        // show only one parent forum description
                        break;
                    }
                }
            }
        }

        /**
         * Format and show forum description
         *
         * @param int $forum_id
         */
        function _action_show_description($forum_id)
        {
            if (function_exists('bbp_get_forum_content'))
            {
                $description = bbp_get_forum_content($forum_id);
                if (!empty($description))
                {
                    echo '<div class="bbwptw-description">' . $description . '</div>' . self::css_once_forum_description();
                }
            }
        }

        /**
         * Get an array of all the parent pages in order from most distant to closest.
         *
         * @return array
         */
        function _get_post_ancestors_reversed()
        {
            $parent = array();

            $post = get_post();
            if ($post && isset($post->ID))
            {
                $ancestors = get_post_ancestors($post->ID);
                if (is_array($ancestors))
                {
                    $parent = array_reverse($ancestors);
                }
            }

            return $parent;
        }

        function action_author_redirect()
        {
            global $wp_query;
            if (!empty($wp_query) && $wp_query->is_author())
            {
                $user = $wp_query->get_queried_object();

                if (!empty($user) && isset($user->ID))
                {
                    $user_post_count = count_user_posts($user->ID, 'post', true);
                    if (!$user_post_count)
                    {
                        // no posts check for topis
                        $user_post_count_forum = count_user_posts($user->ID, array('topic', 'reply'), true);
                        if ($user_post_count_forum)
                        {
                            // redirect to user profile in forum
                            if (function_exists('bbp_get_user_profile_url'))
                            {
                                wp_redirect(bbp_get_user_profile_url($user->ID));
                                exit;
                            }
                        }
                    }
                }
            }
        }

        /**
         * setup plugin css and js
         */
        function callback_for_setting_up_scripts($hook)
        {

            // plugin settings page, widgets page
            $add_css = ('settings_page_' . self::ID === $hook) || ('widgets.php' === $hook);

            // any bbpress page
            // $add_css = $add_css || self::is_body_class('bbpress');
            // settings_page_bbpress-wp-tweaks
            if ($add_css)
            {
                // get current version wp + plugin
                global $wp_version;
                $ver = esc_attr($wp_version . '-' . self::VERSION);

                wp_enqueue_style(self::ID, plugins_url('style.css', __FILE__), array(), $ver);
            }
        }

        /**
         * Display login button for not logged in user to add new topic or send reply
         */
        function action_display_login_buttons()
        {
            if (!function_exists('bbp_current_user_can_access_create_reply_form') || !function_exists('bbp_current_user_can_access_create_topic_form'))
            {
                return;
            }

            // display login buttons if required
            if ((!bbp_current_user_can_access_create_reply_form() || !bbp_current_user_can_access_create_topic_form()) && !is_user_logged_in())
            {
                // get curretn url to redirect back
                $redirect_to = self::url_redirect();

                $login_btn_template = self::get_option('login_btn_template', $this->default_login_btn_template);

                $arr_replace = array(
                    '{login_url}'     => esc_url(wp_login_url($redirect_to)),
                    '{login_text}'    => esc_html(__('Log in', 'bbpress-wp-tweaks')),
                    '{register_url}'  => esc_url(wp_registration_url()),
                    '{register_text}' => esc_html(__('Register', 'bbpress-wp-tweaks')),
                );

                echo '<div class="bbwptw-login-register-links">' . str_replace(array_keys($arr_replace), array_values($arr_replace), $login_btn_template) . '</div>';
            }
        }

        static public function url_redirect()
        {
            return isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : home_url('/');
        }

        /**
         * Register sidebar for forum
         *
         * @uses register_sidebar()
         */
        function action_register_sidebar()
        {

            global $wp_registered_sidebars;

            // check if it replaces any sidebar
            $sidebar_target = $this->get_option_sidebar_target();

            if ($sidebar_target !== 'none')
            {
                $sidebar_title = $sidebar_target;
                if (is_array($wp_registered_sidebars) && isset($wp_registered_sidebars[$sidebar_target]) && !empty($wp_registered_sidebars[$sidebar_target]['name']))
                {
                    $sidebar_title = $wp_registered_sidebars[$sidebar_target]['name'];
                }

                $sidebar_action_name = self::sidebar_action_names(self::get_option('sidebar_action', 'replace'));

                register_sidebar(array(
                    'name'          => __('bbPress sidebar', 'bbpress-wp-tweaks'),
                    'id'            => $this->sidebar_id,
                    'description'   => sprintf(__('The sidebar for bbPress forum (%1$s - "%2$s" on forum pages) ', 'bbpress-wp-tweaks'), esc_html($sidebar_action_name), esc_html($sidebar_title)),
                    'before_widget' => '<aside id="%1$s" class="widget %2$s">',
                    'after_widget'  => '</aside>',
                    'before_title'  => '<h3 class="widget-title">',
                    'after_title'   => '</h3>',
                ));
            }
        }

        static public function sidebar_action_names($key = null)
        {
            $return = array(
                'replace' => __('Replace', 'bbpress-wp-tweaks'),
                'prepend' => __('Prepend', 'bbpress-wp-tweaks'),
                'append'  => __('Append', 'bbpress-wp-tweaks')
            );

            if (!is_null($key))
            {
                if (isset($return[$key]))
                {
                    return $return[$key];
                }
                else
                {
                    return $key;
                }
            }

            return $return;
        }

        /**
         * Is page related to bbpress
         * 
         * @return bool
         */
        static public function is_bbpress()
        {
            return function_exists('is_bbpress') && is_bbpress();
        }

        /**
         * If set to use bbpress sidebar then show it on bbpress pages
         *
         * @param type $data
         * @return type
         */
        function filter_sidebars_widgets($data)
        {
            //echo '[filter_sidebars_widgets]';
            //print_r($data);
            // if bbpress enabled and main sidebar requested
            // check if current page is bbpress page
            if (!is_array($data))
            {
                return $data;
            }

            $sidebar_target = $this->get_option_sidebar_target();
            $sidebar_action = self::get_option('sidebar_action', 'replace');

            if (self::is_bbp_active() && self::is_bbpress() && $sidebar_target !== 'none' && isset($data[$sidebar_target]) && !empty($data[$this->sidebar_id]))
            {
                $bbp_widgets = is_array($data[$this->sidebar_id]) ? $data[$this->sidebar_id] : array();
                $target_widgets = is_array($data[$sidebar_target]) ? $data[$sidebar_target] : array();

                switch ($sidebar_action)
                {
                    case 'prepend':
                        $data[$sidebar_target] = array_merge($bbp_widgets, $target_widgets);
                        break;
                    case 'append':
                        $data[$sidebar_target] = array_merge($target_widgets, $bbp_widgets);
                        break;
                    case 'replace':
                    default:
                        $data[$sidebar_target] = $bbp_widgets;
                        break;
                }
            }
            // return modified widgets array
            return $data;
        }

        /**
         * true if it is bbpress page. used when rendering customizer sidebars
         *
         * @param type $is_active_sidebar
         * @param type $index
         * @return boolean
         */
        function filter_is_active_sidebar($is_active_sidebar, $index)
        {
            // echo 'filter_is_active_sidebar:' . $is_active_sidebar . ':' . $index;
            if ($index === $this->sidebar_id)
            {

                if (self::is_bbpress())
                {
                    $is_active_sidebar = true;
                }
                else
                {
                    $is_active_sidebar = false;
                }
            }

            return $is_active_sidebar;
        }

        /**
         * reorder priority of template files to use as forum wrapper. move saved forum wrapper to the beginning of array
         *
         */
        function filter_bbp_get_theme_compat_templates($templates)
        {

            /*
              $templates = array(
              'bbpress.php',
              'forum.php',
              'page.php',
              'single.php',
              'index.php'
              );
             */

            if (!is_array($templates))
            {
                return $templates;
            }

            // searhced for bbpress compatible theme files . then bbpress page is requested
            $this->bbp_templates = $templates;

            //return $templates;
            $return = array();

            $wrapper = self::get_option('wrapper');
            if (!empty($wrapper))
            {
                if ($wrapper === 'custom_wrapper')
                {
                    $wrapper_custom = self::get_option('wrapper_custom');
                    if (!empty($wrapper_custom))
                    {
                        $return[$wrapper_custom] = $wrapper_custom;
                    }
                }
                else
                {
                    $return[$wrapper] = $wrapper;
                }
            }


            foreach ($templates as $t)
            {
                if (!isset($return[$t]))
                {
                    $return[$t] = $t;
                }
            }

            $return = array_keys($return);

            //echo '[filter_bbp_get_theme_compat_templates]';
            //print_r($return);
            //print_r($templates);
            return $return;
        }

        /**
         *  add settings link to plugin listing
         */
        function filter_plugin_actions($links, $file)
        {
            //Static so we don't call plugin_basename on every plugin row.
            static $this_plugin = null;
            if (is_null($this_plugin))
            {
                $this_plugin = plugin_basename(__FILE__);
            }
            if ($file == $this_plugin && is_array($links))
            {
                $settings_link = '<a href="options-general.php?page=bbpress-wp-tweaks">' . __('Settings', 'bbpress-wp-tweaks') . '</a>';
                array_unshift($links, $settings_link); // before other links
            }
            return $links;
        }

        /**
         * Add font size fix to bbpress front end if enabled
         */
        function action_custom_css_font_size()
        {
            $font_size = self::get_option('font_size');

            $arr_font_size = array(
                'XL' => 1.8,
                'L'  => 1.5,
                'M'  => 1.2,
                'S'  => 0.8,
                'XS' => 0.6
            );

            // bbpress related front page 
            if (isset($arr_font_size[$font_size]) && self::is_body_class('bbpress'))
            {

                $css_handle = self::ID . '-font-size';

                $set_font_size = $arr_font_size[$font_size];
                $set_font_size_s = round($set_font_size * 0.9, 1);
                $set_font_size_xs = round($set_font_size_s * 0.9, 1);
                $set_font_size_2xs = round($set_font_size_xs * 0.9, 1);

                // 1. Register a new (empty) stylesheet handle if it doesn't exist
                //    No dependencies, no version, all media
                wp_register_style($css_handle, false, array(), null, 'all');

                // 2. Enqueue the registered stylesheet (now it will be loaded)
                wp_enqueue_style($css_handle);

                // 3. Add code to stylesheet
                wp_add_inline_style($css_handle, '
                    /* ' . $css_handle . ' */
                   
                   body #bbpress-forums,
                   body #bbpress-forums ul.bbp-forums,
                   body #bbpress-forums ul.bbp-lead-topic,
                   body #bbpress-forums ul.bbp-replies,
                   body #bbpress-forums ul.bbp-search-results,
                   body #bbpress-forums ul.bbp-topics,
                   body #bbpress-forums .bbp-forum-info .bbp-forum-content, 
                   body #bbpress-forums p.bbp-topic-meta,
                   body div.bbp-template-notice li,
                   body div.bbp-template-notice p,
                   body div.bbp-breadcrumb, 
                   body div.bbp-topic-tags,
                   body span.bbp-admin-links a,
                   body #bbpress-forums div.bbp-the-content-wrapper textarea.bbp-the-content
                   {
                     font-size:' . $set_font_size . 'rem; line-height:1.3;
                   }
                   body #bbpress-forums .bbp-forum-info .bbp-forum-content, 
                   body #bbpress-forums p.bbp-topic-meta,
                   body div.bbp-breadcrumb, 
                   body div.bbp-topic-tags                   
                   {
                    font-size:' . $set_font_size_s . 'rem;
                   }
                   body span.bbp-admin-links a,
                   body #bbpress-forums .bbp-forums-list .bbp-forum
                   {
                    font-size:' . $set_font_size_2xs . 'rem;
                   }
                   body #bbpress-forums fieldset.bbp-form input[type=password], 
                   body #bbpress-forums fieldset.bbp-form input[type=text], 
                   body #bbpress-forums fieldset.bbp-form select
                   {
                    height:initial;
                   }
                ');
            }
        }

        /**
         *  Register the admin menu
         */
        function AddAdminMenu()
        {
            add_options_page(__('bbPress WP Tweaks', 'bbpress-wp-tweaks'), __('bbPress WP Tweaks', 'bbpress-wp-tweaks'), 'manage_options', 'bbpress-wp-tweaks', array($this, 'options_page'));

            //call register settings function

            add_action('admin_init', array($this, 'page_init'));
        }

        /**
         * Check if bbpress plugin installed and activated
         */
        static public function is_bbp_active()
        {
            if (is_null(self::$is_bbp))
            {
                self::$is_bbp = function_exists('bbp_logout_link') && function_exists('bbp_get_theme_compat_templates');
            }
            return self::$is_bbp;
        }

        /**
         * Check if wp uses block theme
         */
        static public function is_block_theme()
        {
            if (is_null(self::$is_block_theme))
            {
                self::$is_block_theme = function_exists('wp_is_block_theme') && wp_is_block_theme();
            }
            return self::$is_block_theme;
        }

        /**
         * Check if body has given class:
         * 		bbpress					-> all bbpress pages
         * 		forum-archive			-> forum home page, all forums
         * 		forum, single-forum		-> forum child or parent
         * 		topic, single-topic		-> forum topic
         * 		bbp-user-page			-> forum profile page and subs
         * 		general: logged-in
         *
         * @param string $str
         * @return boolean
         */
        static public function is_body_class($str)
        {
            $classes = get_body_class();
            return !empty($str) && is_array($classes) && in_array($str, $classes, true);
        }

        /**
         * The options page for this plugin
         */
        function options_page()
        {
            // update old options with new array variable
            $this->update_plugin_DB();

            // Set class property
            ?>
            <div class="wrap">
                <h1><?php _e('bbPress WP Tweaks', 'bbpress-wp-tweaks'); ?> <em class="bbwptw-header-info"> — by <a href="https://veppa.com/" target="_blank">veppa.com</a></em></h1>
                <?php
                if (!self::is_bbp_active())
                {
                    // no bbpress detected.
                    echo '<div id="message" class="error notice"><p>'
                    . __('bbPress installation is not detected. This plugin works with bbPress. <a href="plugins.php">Please install and activate bbPress plugin first.</a>', 'bbpress-wp-tweaks')
                    . '</p></div>';
                    // close wrap div
                    echo '</div>';
                    return;
                }
                ?>


                <div class="bbwptw-main">
                    <form method="post" action="options.php">
                        <?php
                        // This prints out all hidden setting fields
                        settings_fields('bbpress-wp-tweaks');
                        do_settings_sections('bbpress-wp-tweaks-admin');
                        submit_button();
                        ?>
                    </form>
                </div>
                <div class="bbwptw-side">
                    <div class="bbwptw-box">
                        <h3><?php _e('Docs and Help', 'bbpress-wp-tweaks'); ?></h3>
                        <ul>
                            <li><a href="http://veppa.com/bbpress-wp-tweaks/?utm_source=wp&utm_medium=plugin&utm_campaign=options#doc" target="_blank"><?php _e('Documentation', 'bbpress-wp-tweaks'); ?></a></li>
                            <li><a href="https://wordpress.org/support/plugin/bbpress-wp-tweaks" target="_blank"><?php _e('Support', 'bbpress-wp-tweaks'); ?></a></li>
                        </ul>

                        <h3><?php _e('Do you like bbPress WP tweaks?', 'bbpress-wp-tweaks'); ?></h3>
                        <p><?php _e('If you\'re happy with plugin, there\'s a few things you can do to let others know:', 'bbpress-wp-tweaks'); ?></p>
                        <ul>
                            <li><a href="http://veppa.com/bbpress-wp-tweaks/?utm_source=wp&utm_medium=plugin&utm_campaign=options#comments" target="_blank"><?php _e('Leave a Comment', 'bbpress-wp-tweaks'); ?></a></li>
                            <li><a href="https://wordpress.org/support/plugin/bbpress-wp-tweaks/reviews/#new-post" target="_blank"><?php _e('Give a good rating on WordPress.org', 'bbpress-wp-tweaks'); ?></a></li>
                        </ul>

                        <h3><?php _e('More', 'bbpress-wp-tweaks'); ?></h3>
                        <ul>
                            <li><a href="https://veppa.com/improve-pagespeed/" target="_blank"><?php _e('Get PageSpeed Score 100 ~ video', 'bbpress-wp-tweaks'); ?></a></li>
                            <li><a href="https://veppa.com/share-button/" target="_blank"><?php _e('Fast Native Share Button ~ without plugin', 'bbpress-wp-tweaks'); ?></a></li>
                            <li><a href="https://veppa.com/http-requests-manager/" target="_blank"><?php _e('WP_HTTP Manager ~ admin speed', 'bbpress-wp-tweaks'); ?></a></li>
                        </ul>

                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * get plugin option by name
         *
         * @param string $name
         * @param type $default
         * @return string
         */
        static public function get_option($name, $default = null)
        {
            self::option_init();

            if (!isset(self::$options[$name]))
            {
                if (is_null($default))
                {
                    return '';
                }
                else
                {
                    return $default;
                }
            }

            return self::$options[$name];
        }

        /**
         * Update plugin related option 
         * 
         * @param string $name
         * @param type $value
         * @return bool
         */
        static public function update_option($name, $value = '')
        {
            // init 
            self::option_init();

            // set new value 
            self::$options[$name] = $value;

            $return = update_option(self::ID, self::$options, false);
            if (!$return)
            {
                // might be conflict with cached option. delete cache 
                wp_cache_delete(self::ID, 'option');

                // try again saving option
                $return = update_option(self::ID, self::$options, false);
            }

            return $return;
        }

        /**
         * Init $options variable, load from general wp options.
         */
        static public function option_init()
        {
            if (is_null(self::$options) || !is_array(self::$options))
            {
                self::$options = get_option(self::ID, array());
                if (!is_array(self::$options))
                {
                    self::$options = array();
                }
            }
        }

        /**
         * return forum input field name
         *
         * @param string $name
         * @return string
         */
        static public function get_name($name)
        {
            return self::ID . '[' . $name . ']';
        }

        /**
         * Register and add settings page
         */
        public function page_init()
        {
            // register settings page and sanitization function to call before saving plugin settings
            register_setting(
                    self::ID, // Option group 'bbpress-wp-tweaks'
                    self::ID, // Option name 'bbpress-wp-tweaks'
                    array($this, 'sanitize') // Sanitize
            );

            /* SECTION wrapper_sidebar */
            add_settings_section(
                    'wrapper_sidebar', // ID
                    __('bbPress wrapper and sidebar settings', 'bbpress-wp-tweaks'), // Title
                    array($this, 'print_info_wrapper_sidebar'), // Callback
                    'bbpress-wp-tweaks-admin' // Page
            );

            add_settings_field(
                    'wrapper', // ID
                    __('Default forum wrapper', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_wrapper'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'wrapper_sidebar' // Section
            );

            add_settings_field(
                    'sidebar', // ID
                    __('bbPress sidebar', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_sidebar'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'wrapper_sidebar'// Section
            );

            /* SECTION tweaks */
            add_settings_section(
                    'tweaks', // ID
                    __('Forum tweaks', 'bbpress-wp-tweaks'), // Title
                    null, // Callback
                    'bbpress-wp-tweaks-admin' // Page
            );

            add_settings_field(
                    'font_size', // ID
                    __('Font size', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_font_size'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'tweaks' // Section
            );

            add_settings_field(
                    'login_btn_show', // ID
                    __('Login/register buttons', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_login_btn_show'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'tweaks' // Section
            );

            add_settings_field(
                    'login_btn_template', // ID
                    __('Login/register button template', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_login_btn_template'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'tweaks' // Section
            );

            add_settings_field(
                    'show_description', // ID
                    __('Show forum description', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_show_description'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'tweaks' // Section
            );

            add_settings_field(
                    'author_redirect', // ID
                    __('Author redirect', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_author_redirect'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'tweaks' // Section
            );

            add_settings_field(
                    'user_columns', // ID
                    __('Forum columns in users', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_user_columns'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'tweaks' // Section
            );

            add_settings_field(
                    'widgets', // ID
                    __('Widgets', 'bbpress-wp-tweaks'), // Title
                    array($this, 'callback_widgets'), // Callback
                    'bbpress-wp-tweaks-admin', // Page
                    'tweaks' // Section
            );
        }

        /**
         * Sanitize options page inputs before saving to DB
         * it is called as callback defined in page_init()
         * 
         * @param array $input
         * @return string
         */
        function sanitize($input)
        {
            $input = is_array($input) ? $input : array();

            /**
             * option names listed here will be saved.
             * 'keep' value used to preserve previously saved classic theme value
             */
            $arr_allowed_fields = array(
                'wrapper'                  => 'keep',
                'wrapper_custom'           => 'keep',
                'sidebar_action'           => 'keep',
                'sidebar_target'           => 'keep',
                'font_size'                => 1,
                'login_btn_show'           => 1,
                'login_btn_template'       => 1,
                'show_description'         => 1,
                'show_description_parents' => 1,
                'show_description_topic'   => 1,
                'show_description_reply'   => 1,
                'author_redirect'          => 1,
                'user_columns'             => 1,
                'widget_login'             => 1,
                'widget_users'             => 1
            );

            $new_input = array();
            foreach ($arr_allowed_fields as $k => $v)
            {
                if (isset($input[$k]))
                {
                    switch ($k)
                    {
                        case 'wrapper_custom':
                            // custom wrapper template defined, use only base name of file
                            $new_input[$k] = sanitize_file_name($input[$k]);
                            break;
                        case 'login_btn_template':
                            // sanitize and keep basic html. remove javascript from this input
                            $new_input[$k] = wp_kses_post($input[$k]);
                            break;
                        default:
                            // sanitize string. remove html 
                            $new_input[$k] = sanitize_text_field($input[$k]);
                    }
                }
                else
                {
                    /**
                     * on block theme keep old classic theme values for some options. 
                     * so when users switches back to classic theme they will be used 
                     * without redefining plugin options every time
                     */
                    if (self::is_block_theme() && $arr_allowed_fields[$k] === 'keep')
                    {
                        // keep old classic theme value
                        $new_input[$k] = self::get_option($k);
                    }


                    if (!isset($new_input[$k]))
                    {
                        // save not set fields as 0. these are checkboxes
                        $new_input[$k] = 0;
                    }
                }
            }

            // make sure wrapper custom text is not 0. It saves as 0 when FSE theme used.
            if (empty($new_input['wrapper_custom']))
            {
                $new_input['wrapper_custom'] = '';
            }

            return $new_input;
        }

        /**
         * Print the Section text
         */
        public function print_info_wrapper_sidebar()
        {

            if (self::is_block_theme())
            {
                echo '<p>'
                . __('You are using <b class="attention">FSE (Full Site Editing) theme</b>. If bbPress is causing a "white screen" instead of displaying your forum pages, install the "Enable bbPress for Block Themes" plugin to resolve the issue. <a href="https://veppa.com/bbpress-wp-tweaks/#bbpress-fse" target="_blank">Learn more →</a>', 'bbpress-wp-tweaks')
                . '</p>';
            }
            else
            {
                echo '<p>'
                . __('Select template file that you prefer bbPress rendered in. Make sure template file is present in your theme directory. If sidebar is not displaying make sure you put some widgets to "bbPress sidebar" in <a href="widgets.php">widgets</a> page then try different forum wrapper from this list.', 'bbpress-wp-tweaks')
                . '</p>';
            }
        }

        /**
         * Get the settings option array and print one of its values
         */
        public function callback_wrapper()
        {
            /* printf(
              '<input type="text" id="id_number" name="my_option_name[id_number]" value="%s" />', isset(self::get_option('id_number')) ? esc_attr(self::get_option('id_number')) : ''
              ); */

            if (self::is_block_theme())
            {
                echo '<p class="attention">' . __('Not available for FSE (Full Site Editing) themes.', 'bbpress-wp-tweaks') . '</p>';
                return false;
            }

            $wrapper = self::get_option('wrapper');
            $wrapper_custom = self::get_option('wrapper_custom');

            // get settings from bbpress plugin
            // ATTENTION :::: $_default_wrapper_file variable used for getting wrappers in correct order. do not delete it.
            if (function_exists('bbp_get_theme_compat_templates'))
            {
                $_default_wrapper_file = '';
                $_default_wrapper_file = bbp_get_theme_compat_templates();
            }

            // make array of possible template wrappers
            $arr_possible_wrapper = array();
            if (is_array($this->bbp_templates))
            {
                foreach ($this->bbp_templates as $t)
                {
                    $file_exists = locate_template($t, false, false);
                    if ($file_exists || $t === $wrapper || $t === 'bbpress.php')
                    {
                        // add only if template file exists or a selected value
                        $arr_possible_wrapper[$t] = $file_exists;
                    }
                }
            }

            // add extra possible wrappers
            if (is_array($this->bbp_templates_extra))
            {
                foreach ($this->bbp_templates_extra as $t)
                {
                    if (isset($arr_possible_wrapper[$t]))
                    {
                        continue;
                    }

                    $file_exists = locate_template($t, false, false);
                    if ($file_exists || $t === $wrapper)
                    {
                        // add only if template file exists or a selected value
                        $arr_possible_wrapper[$t] = $file_exists;
                    }
                }
            }

            foreach ($arr_possible_wrapper as $t => $file_exists):
                ?>
                <label style="font-weight: <?php echo ($file_exists ? 'bold' : 'normal'); ?>;"><input name="<?php echo self::get_name('wrapper'); ?>" type="radio" value="<?php echo esc_attr($t); ?>" <?php checked($t, $wrapper); ?> /> <?php echo esc_html($t); ?></label><br />
            <?php endforeach; ?>


            <label><input name="<?php echo self::get_name('wrapper'); ?>" type="radio" value="wrapper_custom" <?php checked('wrapper_custom', $wrapper); ?> /> <?php echo esc_html(__('Custom template file', 'bbpress-wp-tweaks')); ?></label>
            <input type="text" name="<?php echo self::get_name('wrapper_custom'); ?>" id="wrapper_custom" value="<?php echo esc_attr($wrapper_custom); ?>" />
            <?php
            // chow if custom file exists
            if (!empty($wrapper_custom))
            {
                echo (locate_template($wrapper_custom, false, false) ?
                        '<b>' . __('exists', 'bbpress-wp-tweaks') . '</b>' :
                        __('not-found', 'bbpress-wp-tweaks'));
            }

            echo '<p>' . __('Files with <b>Bold text</b> exist.', 'bbpress-wp-tweaks') . '</p>';
        }

        /**
         * Get the settings option array and print one of its values
         */
        public function callback_sidebar()
        {
            /* printf(
              '<input type="text" id="id_number" name="my_option_name[id_number]" value="%s" />', isset(self::get_option('id_number')) ? esc_attr(self::get_option('id_number')) : ''
              ); */
            global $wp_registered_sidebars;

            if (self::is_block_theme())
            {
                echo '<p class="attention">' . __('Not available for FSE (Full Site Editing) themes.', 'bbpress-wp-tweaks') . '</p>';
                return false;
            }

            $sidebar_target = $this->get_option_sidebar_target();
            $sidebar_action = self::get_option('sidebar_action', 'replace');
            ?>

            <p>
                <label for="sidebar_action"><?php _e('Action:', 'bbpress-wp-tweaks'); ?></label>
                <select name="bbpress-wp-tweaks[sidebar_action]" id="sidebar_action">
                    <option <?php selected($sidebar_action, 'replace'); ?> value="replace"><?php echo __('Replace', 'bbpress-wp-tweaks'); ?></option>
                    <option <?php selected($sidebar_action, 'prepend'); ?> value="prepend"><?php echo __('Prepend', 'bbpress-wp-tweaks'); ?></option>
                    <option <?php selected($sidebar_action, 'append'); ?> value="append"><?php echo __('Append', 'bbpress-wp-tweaks'); ?></option>
                </select>
            </p>
            <p>
                <label for="sidebar_target"><?php _e('Target:', 'bbpress-wp-tweaks'); ?></label>
                <select name="bbpress-wp-tweaks[sidebar_target]" id="sidebar_target">
                    <option <?php selected($sidebar_target, 'none'); ?> value="none"><?php _e('none', 'bbpress-wp-tweaks') ?></option>
            <?php
            if (is_array($wp_registered_sidebars) && !empty($wp_registered_sidebars))
            {
                foreach ($wp_registered_sidebars as $key => $val)
                {
                    if ($key !== $this->sidebar_id && strpos($key, 'inactive') === false)
                    {
                        $name = (!empty($val['name']) && is_string($val['name'])) ? $val['name'] : $key;
                        echo '<option ' . selected($sidebar_target, $key, false) . ' value="' . esc_attr($key) . '">' . esc_html($name) . '</option>';
                    }
                }
            }
            ?>
                </select>
            </p>
            <p><?php _e('Which sidebar to replace/prepend/apppend on all forum pages?', 'bbpress-wp-tweaks'); ?></p>
            <?php
        }

        /**
         * Get the settings option array and print one of its values
         */
        public function callback_widgets()
        {

            echo '<input name="' . self::get_name('widget_login') . '" id="widget_login" type="checkbox" value="1" '
            . checked(self::get_option('widget_login', 1), true, false) . '>
			  <label for="widget_login">' . sprintf(__('Enable widget "%s".', 'bbpress-wp-tweaks'), __('(bbwptw) bbPress Login Links', 'bbpress-wp-tweaks')) . ' </label><br>';

            echo '<input name="' . self::get_name('widget_users') . '" id="widget_users" type="checkbox" value="1" '
            . checked(self::get_option('widget_users', 1), true, false) . '>
			  <label for="widget_users">' . sprintf(__('Enable widget "%s".', 'bbpress-wp-tweaks'), __('(bbwptw) Users', 'bbpress-wp-tweaks')) . ' </label><br>';
        }

        /**
         * Get the settings option array and print one of its values
         */
        public function callback_font_size()
        {
            $font_size = self::get_option('font_size', '');
            ?>
            <p>
                <select name="bbpress-wp-tweaks[font_size]" id="font_size">
                    <option value=""><?php echo __('- default -', 'bbpress-wp-tweaks'); ?></option>
                    <option <?php selected($font_size, 'XL'); ?> value="XL"><?php echo __('XL', 'bbpress-wp-tweaks'); ?></option>
                    <option <?php selected($font_size, 'L'); ?> value="L"><?php echo __('L', 'bbpress-wp-tweaks'); ?></option>
                    <option <?php selected($font_size, 'M'); ?> value="M"><?php echo __('M', 'bbpress-wp-tweaks'); ?></option>
                    <option <?php selected($font_size, 'S'); ?> value="S"><?php echo __('S', 'bbpress-wp-tweaks'); ?></option>
                    <option <?php selected($font_size, 'XS'); ?> value="XS"><?php echo __('XS', 'bbpress-wp-tweaks'); ?></option>
                </select>
            </p>
            <?php
        }

        /**
         * Get the settings option array and print one of its values
         */
        public function callback_login_btn_show()
        {

            echo '<input name="' . self::get_name('login_btn_show') . '" id="login_btn_show" type="checkbox" value="1" ' . checked(self::get_option('login_btn_show', 1), true, false) . '>
			  <label for="login_btn_show">' . __('Add login and register links to the bottom of forum for adding new topic or replying to existing topics.', 'bbpress-wp-tweaks') . ' </label>';
        }

        /**
         * Get the settings option array and print one of its values
         */
        public function callback_login_btn_template()
        {

            echo '<textarea name="' . self::get_name('login_btn_template') . '" id="login_btn_template" rows="4" cols="50" class="large-text code">' . esc_html(self::get_option('login_btn_template', $this->default_login_btn_template)) . '</textarea>
			  <p>' . __('Default:', 'bbpress-wp-tweaks') . ' <code>' . esc_html($this->default_login_btn_template) . '</code></p>';
        }

        /**
         * Get the settings option array and print one of its values
         */
        public function callback_show_description()
        {

            echo '<input name="' . self::get_name('show_description') . '" id="show_description" type="checkbox" value="1" '
            . checked(self::get_option('show_description'), true, false) . '>
			  <label for="show_description">' . __('Show in forum page.', 'bbpress-wp-tweaks') . ' </label><br>';
            echo '<input name="' . self::get_name('show_description_parents') . '" id="show_description_parents" type="checkbox" value="1" '
            . checked(self::get_option('show_description_parents'), true, false) . '>
			  <label for="show_description_parents">' . __('Show descriptions of parent forums.', 'bbpress-wp-tweaks') . ' </label><br>';
            echo '<input name="' . self::get_name('show_description_topic') . '" id="show_description_topic" type="checkbox" value="1" '
            . checked(self::get_option('show_description_topic'), true, false) . '>
			  <label for="show_description_topic">' . __('Show in topics.', 'bbpress-wp-tweaks') . ' </label><br>';
            echo '<input name="' . self::get_name('show_description_reply') . '" id="show_description_reply" type="checkbox" value="1" '
            . checked(self::get_option('show_description_reply'), true, false) . '>
			  <label for="show_description_reply">' . __('Show in replies.', 'bbpress-wp-tweaks') . ' </label>';
        }

        /**
         * redirect to forum profile if author has no blog posts. it is linked from admin when clicked on view user link.
         */
        public function callback_author_redirect()
        {

            echo '<input name="' . self::get_name('author_redirect') . '" id="author_redirect" type="checkbox" value="1" ' . checked(self::get_option('author_redirect', 1), true, false) . '>
			  <label for="author_redirect">' . __('Redirect to forum profile if author has no blog posts.', 'bbpress-wp-tweaks') . ' </label>';
        }

        /**
         * add forum related columns to users page in admin
         */
        public function callback_user_columns()
        {

            echo '<input name="' . self::get_name('user_columns') . '" id="user_columns" type="checkbox" value="1" ' . checked(self::get_option('user_columns', 1), true, false) . '>
			  <label for="user_columns">' . __('Add forum related columns (number of topics, number of replies, registration date, last active date) to Users page in admin.', 'bbpress-wp-tweaks') . ' </label>';
        }

        /**
         * Add bbpress sidebar to customizer if it is forum page
         *
         * @global type $wp_customize
         */
        function action_set_customizer_sidebar()
        {
            global $wp_customize;
            if (!empty($wp_customize))
            {
                // check if bbpress page
                if (self::is_bbpress())
                {
                    is_active_sidebar($this->sidebar_id);
                }
            }
        }

        /**
         * Read stored option value, if not present then guess main sidebar of the theme
         *
         * @global type $wp_registered_sidebars
         * @return string
         */
        function get_option_sidebar_target()
        {
            global $wp_registered_sidebars;

            $return = (string) self::get_option('sidebar_target');

            if (!strlen($return))
            {
                // option not found then get sidebar-1 or first available sidebar id
                if (isset($wp_registered_sidebars['sidebar-1']))
                {
                    $return = 'sidebar-1';
                }
                else
                {
                    // get first registered sidebar
                    if ($wp_registered_sidebars)
                    {
                        foreach ($wp_registered_sidebars as $key => $val)
                        {
                            $return = (string) $key;
                            break;
                        }
                    }
                }
            }

            if (!strlen($return))
            {
                $return = 'none';
            }

            return $return;
        }

        static public function uninstall()
        {
            // delete last_login custom field for all users from usermeta table
            delete_metadata('user', 0, BbpressWpTweaks::KEY_LAST_LOGIN, '', true);

            // delete plugin options
            delete_option(self::ID);
        }
    }

    /**
     * BbpressWpTweaks Login Links Widget
     *
     * Adds a widget which displays the login, register, logout links
     *
     * @uses WP_Widget
     */
    class BbpressWpTweaks_Login_Links_Widget extends WP_Widget
    {

        /**
         * Register the widget
         *
         * @uses register_widget()
         */
        public static function register_widget()
        {
            // do not resgister widget if bbpress is not active
            if (BbpressWpTweaks::is_bbp_active())
            {
                register_widget('BbpressWpTweaks_Login_Links_Widget');
            }
        }

        /**
         * BbpressWpTweaks Login Links Widget
         *
         * Registers the login widget
         *
         * @uses apply_filters() Calls 'bbpresswptweaks_login_links_widget_options' with the
         *                        widget options
         */
        function __construct()
        {
            $widget_ops = apply_filters('bbpresswptweaks_login_links_widget_options', array(
                'classname'   => 'bbpresswptweaks_login_links_widget',
                'description' => __('The login links widget. Displays login, register, logout links.', 'bbpress-wp-tweaks')
            ));

            parent::__construct(false, __('(bbwptw) bbPress Login Links', 'bbpress-wp-tweaks'), $widget_ops);
        }

        /**
         * Displays the output, the login form
         *
         * @param mixed $args Arguments
         * @param array $instance Instance
         * @uses function_exists() to check if bbpress installed
         * @uses apply_filters() Calls 'bbp_login_widget_title' with the title
         * @uses get_template_part() To get the login/logged in form
         */
        function widget($args, $instance)
        {
            if (!function_exists('bbp_logout_link'))
            {
                // no bbress detected then forum login widget is not required
                return false;
            }

            $title = apply_filters('widget_title', empty($instance['title']) ? '' : $instance['title'], $instance, $this->id_base);

            $css_class_logout = isset($instance['css_class_logout']) ? $instance['css_class_logout'] : '';
            $css_class_login = isset($instance['css_class_login']) ? $instance['css_class_login'] : 'bbp-template-notice';
            $show_reg_closed = isset($instance['show_reg_closed']) ? (int) $instance['show_reg_closed'] : 0;

            echo $args['before_widget'];

            if (!empty($title))
            {
                echo $args['before_title'] . esc_html($title) . $args['after_title'];
            }

            // get curretn url to redirect back
            $redirect_to = BbpressWpTweaks::url_redirect();

            if (!is_user_logged_in())
            {
                // get login url
                $login_url = wp_login_url($redirect_to);

                $login_link = '<a href="' . esc_url($login_url) . '" rel="nofollow" class="button login-link">' . esc_html(__('Log in', 'bbpress-wp-tweaks')) . '</a>';
                if (get_option('users_can_register') || $show_reg_closed)
                {
                    // registration is open show register link
                    $login_link .= '  / <a href="' . esc_url(wp_registration_url()) . '" rel="nofollow" class="button register-link">' . esc_html(__('Register', 'bbpress-wp-tweaks')) . '</a>';
                }

                echo '<div class="' . esc_attr($css_class_login) . '">' . $login_link . '</div>';
            }
            else
            {
                $current_user_id = bbp_get_current_user_id();
                ?>
                <div class="bbp-logged-in<?php echo (!empty($css_class_logout) ? ' ' . esc_attr($css_class_logout) : ''); ?>">
                    <a href="<?php bbp_user_profile_url($current_user_id); ?>" class="submit user-submit"><?php echo get_avatar($current_user_id, 40); ?></a>
                    <h4><?php bbp_user_profile_link($current_user_id); ?></h4>
                <?php bbp_logout_link($redirect_to); ?>
                </div>
                    <?php
                }

                echo $args['after_widget'];
            }

            /**
             * Update the login widget options
             *
             * @param array $new_instance The new instance options
             * @param array $old_instance The old instance options
             */
            function update($new_instance, $old_instance)
            {
                $instance = is_array($old_instance) ? $old_instance : array();
                $new_instance = is_array($new_instance) ? $new_instance : array();

                $instance['title'] = isset($new_instance['title']) ? sanitize_text_field($new_instance['title']) : '';
                $instance['css_class_login'] = isset($new_instance['css_class_login']) ? sanitize_text_field($new_instance['css_class_login']) : '';
                $instance['css_class_logout'] = isset($new_instance['css_class_logout']) ? sanitize_text_field($new_instance['css_class_logout']) : '';
                $instance['show_reg_closed'] = !empty($new_instance['show_reg_closed']) ? 1 : 0;

                return $instance;
            }

            /**
             * Output the login links widget options form
             *
             * @param $instance Instance
             * @uses WP_Widget::get_field_id() To output the field id
             * @uses WP_Widget::get_field_name() To output the field name
             */
            function form($instance)
            {
                // Form values
                $title = isset($instance['title']) ? $instance['title'] : __('Forum Login', 'bbpress-wp-tweaks');
                $css_class_logout = isset($instance['css_class_logout']) ? $instance['css_class_logout'] : '';
                $css_class_login = isset($instance['css_class_login']) ? $instance['css_class_login'] : 'bbp-template-notice';
                $show_reg_closed = isset($instance['show_reg_closed']) ? (int) $instance['show_reg_closed'] : 0;
                ?>
            <p>
                <label for="<?php echo $this->get_field_id('title'); ?>"><?php _e('Title:', 'bbpress-wp-tweaks'); ?>
                    <input class="widefat" id="<?php echo $this->get_field_id('title'); ?>" name="<?php echo $this->get_field_name('title'); ?>" type="text" value="<?php echo esc_attr($title); ?>" /></label>
            </p>
            <p>
                <label for="<?php echo $this->get_field_id('css_class_login'); ?>"><?php _e('CSS class login:', 'bbpress-wp-tweaks'); ?>
                    <input class="widefat" id="<?php echo $this->get_field_id('css_class_login'); ?>" name="<?php echo $this->get_field_name('css_class_login'); ?>" type="text" value="<?php echo esc_attr($css_class_login); ?>" /></label>
            <?php echo esc_html(__('default:', 'bbpress-wp-tweaks') . ' bbp-template-notice'); ?>
            </p>
            <p>
                <label for="<?php echo $this->get_field_id('css_class_logout'); ?>"><?php _e('CSS class logout:', 'bbpress-wp-tweaks'); ?>
                    <input class="widefat" id="<?php echo $this->get_field_id('css_class_logout'); ?>" name="<?php echo $this->get_field_name('css_class_logout'); ?>" type="text" value="<?php echo esc_attr($css_class_logout); ?>" /></label>
            </p>
            <?php
            if (!get_option('users_can_register'))
            {
                // display register link even if registration is closed checkbox
                ?>
                <p><input class="checkbox" type="checkbox" id="<?php echo $this->get_field_id('show_reg_closed'); ?>" name="<?php echo $this->get_field_name('show_reg_closed'); ?>" <?php checked($show_reg_closed, 1); ?> value="1">
                    <label for="<?php echo $this->get_field_id('show_reg_closed'); ?>"><?php echo esc_html(__('Display registration link even when registration is closed.', 'bbpress-wp-tweaks')); ?></label>
                </p>
                <?php
            }
            else
            {
                echo 'users_can_register: ' . get_option('users_can_register');
            }
        }
    }

    /**
     * BbpressWpTweaks Users Classic Widget.
     *
     * Compatible with PHP 5.6 - 8.6 and WordPress 4.7 - 7.2.
     *
     * @package BbpressWpTweaks
     */
    class BbpressWpTweaks_Users extends WP_Widget
    {

        /**
         * Register the classic widget and, when supported (WP 5.0+), the block version.
         *
         * @uses register_widget()
         * @return void
         */
        public static function register_widget()
        {
            // Do not register if bbPress is not active.
            if (!BbpressWpTweaks::is_bbp_active())
            {
                return;
            }

            register_widget('BbpressWpTweaks_Users');

            // Register the block equivalent on WordPress 5.0+ where block types exist.
            if (class_exists('BbpressWpTweaks_Users_Block'))
            {
                BbpressWpTweaks_Users_Block::register_block();
            }
        }

        /**
         * Constructor for the classic widget.
         *
         * @uses apply_filters() Calls 'bbpresswptweaks_users_options' with widget options.
         */
        public function __construct()
        {
            $widget_ops = apply_filters('bbpresswptweaks_users_options', array(
                'classname'   => 'bbpresswptweaks_users',
                'description' => __('List active, with most topics, with most replies bbpress users.', 'bbpress-wp-tweaks'),
            ));

            parent::__construct(false, __('(bbwptw) Users', 'bbpress-wp-tweaks'), $widget_ops);
        }

        /**
         * Display the widget output on the front end.
         *
         * @param array $args     Display arguments (`before_widget`, `after_widget`, `before_title`, `after_title`).
         * @param array $instance Saved widget settings.
         * @return void|false
         */
        public function widget($args, $instance)
        {
            if (!BbpressWpTweaks::is_bbp_active())
            {
                return false;
            }

            $args = is_array($args) ? $args : array();
            $instance = is_array($instance) ? $instance : array();

            $before_widget = isset($args['before_widget']) ? $args['before_widget'] : '';
            $after_widget = isset($args['after_widget']) ? $args['after_widget'] : '';
            $before_title = isset($args['before_title']) ? $args['before_title'] : '';
            $after_title = isset($args['after_title']) ? $args['after_title'] : '';

            $html = BbpressWpTweaks_Users_Block::render_users_markup(
                    $instance,
                    $before_widget,
                    $after_widget,
                    $before_title,
                    $after_title
            );

            if ('' === $html)
            {
                return false;
            }

            // Output is already escaped inside render_users_markup().
            echo $html;
        }

        /**
         * Sanitize and update classic widget options.
         *
         * @param array $new_instance New settings submitted by the user.
         * @param array $old_instance Previous saved settings.
         * @return array Sanitized settings array.
         */
        public function update($new_instance, $old_instance)
        {
            $old_instance = is_array($old_instance) ? $old_instance : array();
            $new_instance = is_array($new_instance) ? $new_instance : array();

            // Merge with old instance so any extra keys are preserved if needed.
            $sanitized = BbpressWpTweaks_Users_Block::sanitize_options($new_instance);

            $old_instance['title'] = $sanitized['title'];
            $old_instance['limit'] = $sanitized['limit'];
            $old_instance['order_by'] = $sanitized['order_by'];

            return $old_instance;
        }

        /**
         * Output the classic widget settings form in wp-admin.
         *
         * @param array $instance Current widget settings.
         * @return void
         */
        public function form($instance)
        {
            $instance = is_array($instance) ? $instance : array();
            $title = isset($instance['title']) ? $instance['title'] : '';
            $limit = isset($instance['limit']) ? absint($instance['limit']) : BbpressWpTweaks_Users_Block::DEFAULT_LIMIT;
            if ($limit <= 0)
            {
                $limit = BbpressWpTweaks_Users_Block::DEFAULT_LIMIT;
            }
            $order_by = isset($instance['order_by']) ? $instance['order_by'] : 'topics';
            ?>
            <p>
                <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php _e('Title:', 'bbpress-wp-tweaks'); ?>
                    <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text" value="<?php echo esc_attr($title); ?>" />
                </label>
            </p>
            <p>
                <label for="<?php echo esc_attr($this->get_field_id('order_by')); ?>"><?php _e('Order by:', 'bbpress-wp-tweaks'); ?>
                    <select class="widefat" name="<?php echo esc_attr($this->get_field_name('order_by')); ?>" id="<?php echo esc_attr($this->get_field_id('order_by')); ?>">
                        <option value="topics" <?php selected('topics', $order_by); ?>><?php _e('Most topics', 'bbpress-wp-tweaks'); ?></option>
                        <option value="replies" <?php selected('replies', $order_by); ?>><?php _e('Most replies', 'bbpress-wp-tweaks'); ?></option>
                        <option value="active" <?php selected('active', $order_by); ?>><?php _e('Active', 'bbpress-wp-tweaks'); ?></option>
                        <option value="online" <?php selected('online', $order_by); ?>><?php _e('Online', 'bbpress-wp-tweaks'); ?></option>
                        <option value="new" <?php selected('new', $order_by); ?>><?php _e('New', 'bbpress-wp-tweaks'); ?></option>
                        <option value="old" <?php selected('old', $order_by); ?>><?php _e('Old', 'bbpress-wp-tweaks'); ?></option>
                    </select>
                </label>
            </p>
            <p>
                <label for="<?php echo esc_attr($this->get_field_id('limit')); ?>"><?php _e('Limit:', 'bbpress-wp-tweaks'); ?>
                    <input class="widefat" id="<?php echo esc_attr($this->get_field_id('limit')); ?>" name="<?php echo esc_attr($this->get_field_name('limit')); ?>" type="number" min="1" max="<?php echo (int) BbpressWpTweaks_Users_Block::MAX_LIMIT; ?>" value="<?php echo esc_attr($limit); ?>" />
                </label>
            </p>
            <?php
        }
    }

    /**
     * BbpressWpTweaks Users Block & Shared Query/Render Helper.
     *
     * Provides a dynamic Gutenberg / Block Theme block equivalent to `BbpressWpTweaks_Users`
     * while keeping full compatibility with PHP 5.6 - 8.6 and WordPress 4.7 - 7.2.
     *
     * @package BbpressWpTweaks
     */
    class BbpressWpTweaks_Users_Block
    {

        /**
         * Block name (namespace/slug). Must be lowercase alphanumeric and hyphens.
         *
         * @var string
         */
        const BLOCK_NAME = 'bbpress-wp-tweaks/users';

        /**
         * Default number of users to display.
         *
         * @var int
         */
        const DEFAULT_LIMIT = 10;

        /**
         * Maximum number of users allowed per query.
         *
         * @var int
         */
        const MAX_LIMIT = 100;

        /**
         * register once
         * 
         * @var bool
         */
        private static $block_registered = false;

        /**
         * Register the block type if the Block Editor API exists (WordPress 5.0+).
         *
         * On WordPress 4.7 - 4.9, `register_block_type` does not exist, so this safely
         * returns without fatal errors while classic `WP_Widget` continues working.
         *
         * @return void
         */
        public static function register_block()
        {
            // Only register if bbPress is active, matching the classic widget behavior.
            if (!BbpressWpTweaks::is_bbp_active())
            {
                return;
            }

            // Guard for WordPress < 5.0 where the block editor was not yet in core.
            if (!function_exists('register_block_type'))
            {
                return;
            }

            // block already registered
            if (self::$block_registered)
            {
                return;
            }

            // Avoid duplicate registration if called more than once.
            if (class_exists('WP_Block_Type_Registry'))
            {
                $registry = WP_Block_Type_Registry::get_instance();
                if ($registry->is_registered(self::BLOCK_NAME))
                {
                    return;
                }
            }

            // Register optional editor script only if core block editor scripts are registered.
            $editor_script_handle = self::register_editor_script();

            // Build registration arguments using PHP 5.6-compatible array syntax.
            $args = array(
                'render_callback' => array(__CLASS__, 'render_block'),
                'attributes'      => array(
                    'title'   => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                    'orderBy' => array(
                        'type'    => 'string',
                        'default' => 'topics',
                    ),
                    'limit'   => array(
                        'type'    => 'number',
                        'default' => self::DEFAULT_LIMIT,
                    ),
                ),
            );

            // Attach the editor script if available (WP 5.0+).
            if (!empty($editor_script_handle))
            {
                $args['editor_script'] = $editor_script_handle;
            }

            register_block_type(self::BLOCK_NAME, $args);

            self::$block_registered = true;
        }

        /**
         * Register a lightweight inline editor script that renders a live server-side
         * preview inside the block editor (WP 5.0 - 7.2) using plain ES5 JavaScript.
         *
         * @return string Script handle if registered, or empty string if unavailable.
         */
        protected static function register_editor_script()
        {
            if (!function_exists('wp_register_script') || !function_exists('wp_add_inline_script'))
            {
                return '';
            }

            // Ensure core block editor scripts exist (WordPress 5.0+).
            if (!wp_script_is('wp-blocks', 'registered') && !wp_script_is('wp-blocks', 'enqueued'))
            {
                return '';
            }

            $handle = 'bbpress-wp-tweaks-users-block-editor';

            // Include wp-server-side-render when registered (WP 5.6+) without failing on older WP versions.
            $deps = array('wp-blocks', 'wp-element', 'wp-components', 'wp-i18n');
            if (wp_script_is('wp-block-editor', 'registered') || wp_script_is('wp-block-editor', 'enqueued'))
            {
                $deps[] = 'wp-block-editor';
            }
            elseif (wp_script_is('wp-editor', 'registered') || wp_script_is('wp-editor', 'enqueued'))
            {
                $deps[] = 'wp-editor';
            }
            if (wp_script_is('wp-server-side-render', 'registered') || wp_script_is('wp-server-side-render', 'enqueued'))
            {
                $deps[] = 'wp-server-side-render';
            }

            wp_register_script(
                    $handle,
                    false,
                    $deps,
                    defined('BBPRESS_WP_TWEAKS_VERSION') ? BBPRESS_WP_TWEAKS_VERSION : '1.0.0',
                    true
            );

            $strings = array(
                'title'         => __('(bbwptw) Users', 'bbpress-wp-tweaks'),
                'description'   => __('List active, with most topics, with most replies bbPress users.', 'bbpress-wp-tweaks'),
                'settingsLabel' => __('Users List Settings', 'bbpress-wp-tweaks'),
                'titleLabel'    => __('Title', 'bbpress-wp-tweaks'),
                'orderByLabel'  => __('Order by', 'bbpress-wp-tweaks'),
                'limitLabel'    => __('Limit', 'bbpress-wp-tweaks'),
                'fallbackNote'  => __('Live preview requires ServerSideRender (WP 5.6+). Frontend renders full list.', 'bbpress-wp-tweaks'),
                'orders'        => array(
                    array('value' => 'topics', 'label' => __('Most topics', 'bbpress-wp-tweaks')),
                    array('value' => 'replies', 'label' => __('Most replies', 'bbpress-wp-tweaks')),
                    array('value' => 'active', 'label' => __('Active', 'bbpress-wp-tweaks')),
                    array('value' => 'online', 'label' => __('Online', 'bbpress-wp-tweaks')),
                    array('value' => 'new', 'label' => __('New', 'bbpress-wp-tweaks')),
                    array('value' => 'old', 'label' => __('Old', 'bbpress-wp-tweaks')),
                ),
            );

            $json_strings = function_exists('wp_json_encode') ? wp_json_encode($strings) : json_encode($strings);

            // ES5 JavaScript: renders live ServerSideRender preview + sidebar InspectorControls.
            $inline_js = '(function(wp){'
                    . 'if(!wp || !wp.blocks || !wp.element){return;}'
                    . 'var el = wp.element.createElement;'
                    . 'var Fragment = wp.element.Fragment;'
                    . 'var InspectorControls = (wp.blockEditor && wp.blockEditor.InspectorControls) ? wp.blockEditor.InspectorControls : ((wp.editor && wp.editor.InspectorControls) ? wp.editor.InspectorControls : null);'
                    . 'var ServerSideRender = wp.serverSideRender ? wp.serverSideRender : ((wp.components && wp.components.ServerSideRender) ? wp.components.ServerSideRender : null);'
                    . 'var PanelBody = wp.components ? wp.components.PanelBody : null;'
                    . 'var TextControl = wp.components ? wp.components.TextControl : null;'
                    . 'var SelectControl = wp.components ? wp.components.SelectControl : null;'
                    . 'var RangeControl = wp.components ? wp.components.RangeControl : null;'
                    . 'var i18n = ' . $json_strings . ';'
                    . 'wp.blocks.registerBlockType("' . esc_js(self::BLOCK_NAME) . '",{'
                    . 'title: i18n.title,'
                    . 'description: i18n.description,'
                    . 'icon: "groups",'
                    . 'category: "widgets",'
                    . 'attributes: {'
                    . 'title: { type: "string", default: "" },'
                    . 'orderBy: { type: "string", default: "topics" },'
                    . 'limit: { type: "number", default: ' . (int) self::DEFAULT_LIMIT . ' }'
                    . '},'
                    . 'edit: function(props){'
                    . 'var attrs = props.attributes || {};'
                    . 'var setAttr = props.setAttributes;'
                    . 'var inspector = null;'
                    . 'if(InspectorControls && PanelBody){'
                    . 'var controls = [];'
                    . 'if(TextControl){controls.push(el(TextControl,{key:"t",label:i18n.titleLabel,value:attrs.title || "",onChange:function(val){setAttr({title:val});}}));}'
                    . 'if(SelectControl){controls.push(el(SelectControl,{key:"o",label:i18n.orderByLabel,value:attrs.orderBy || "topics",options:i18n.orders,onChange:function(val){setAttr({orderBy:val});}}));}'
                    . 'if(RangeControl){controls.push(el(RangeControl,{key:"l",label:i18n.limitLabel,value:typeof attrs.limit === "number" ? attrs.limit : ' . (int) self::DEFAULT_LIMIT . ',min:1,max:' . (int) self::MAX_LIMIT . ',onChange:function(val){setAttr({limit:val});}}));}'
                    . 'inspector = el(InspectorControls,{},el(PanelBody,{title:i18n.settingsLabel,initialOpen:true},controls));'
                    . '}'
                    . 'var preview = null;'
                    . 'if(ServerSideRender){'
                    . 'preview = el(ServerSideRender,{key:"ssr",block:"' . esc_js(self::BLOCK_NAME) . '",attributes:attrs});'
                    . '} else {'
                    . 'preview = el("div",{key:"fb",style:{padding:"12px 16px",border:"1px solid #ccd0d4",background:"#fff"}},i18n.fallbackNote);'
                    . '}'
                    . 'return el(Fragment,{},[inspector,el("div",{key:"wrap",className:props.className || ""},preview)]);'
                    . '},'
                    . 'save: function(){ return null; }'
                    . '});'
                    . '})(window.wp);';

            wp_add_inline_script($handle, $inline_js, 'after');

            return $handle;
        }

        /**
         * Render callback for the Gutenberg / Site Editor block.
         *
         * Maps block camelCase attributes (`orderBy`, `limit`, `title`) to the shared
         * normalization and rendering routine used by `BbpressWpTweaks_Users`.
         *
         * @param array  $attributes Block attributes from editor/markup.
         * @param string $content    Saved inner block content (unused for dynamic block).
         * @return string Rendered HTML markup.
         */
        public static function render_block($attributes, $content = '')
        {
            if (!BbpressWpTweaks::is_bbp_active())
            {
                return '';
            }

            $attributes = is_array($attributes) ? $attributes : array();

            // Translate camelCase block attributes to the shared option array format.
            $raw_options = array(
                'title'    => isset($attributes['title']) ? $attributes['title'] : '',
                'order_by' => isset($attributes['orderBy']) ? $attributes['orderBy'] : 'topics',
                'limit'    => isset($attributes['limit']) ? $attributes['limit'] : self::DEFAULT_LIMIT,
            );

            // Optional wrapper attributes helper introduced in WordPress 5.6+.
            $wrapper_attributes = '';
            if (function_exists('get_block_wrapper_attributes'))
            {
                $wrapper_attributes = get_block_wrapper_attributes(array(
                    'class' => 'widget bbpresswptweaks_users',
                ));
            }

            $wrapper_open = !empty($wrapper_attributes) ? '<div ' . $wrapper_attributes . '>' : '<div class="widget bbpresswptweaks_users wp-block-bbpress-wp-tweaks-users">';
            $wrapper_close = '</div>';

            return self::render_users_markup($raw_options, $wrapper_open, $wrapper_close, '', '');
        }

        /**
         * Normalize and validate widget or block options (`title`, `order_by`, `limit`).
         *
         * @param array $raw_options Raw input options.
         * @return array Sanitized options array.
         */
        public static function sanitize_options($raw_options)
        {
            $raw_options = is_array($raw_options) ? $raw_options : array();

            $allowed_orders = array('topics', 'replies', 'active', 'online', 'new', 'old');

            $title = isset($raw_options['title']) ? sanitize_text_field($raw_options['title']) : '';

            $limit = isset($raw_options['limit']) ? absint($raw_options['limit']) : self::DEFAULT_LIMIT;

            if ($limit <= 0)
            {
                $limit = self::DEFAULT_LIMIT;
            }
            if ($limit > self::MAX_LIMIT)
            {
                $limit = self::MAX_LIMIT;
            }

            $order_by = (isset($raw_options['order_by']) && in_array($raw_options['order_by'], $allowed_orders, true)) ? $raw_options['order_by'] : 'topics';

            return array(
                'title'    => $title,
                'order_by' => $order_by,
                'limit'    => $limit,
            );
        }

        /**
         * Execute the `WP_User_Query` and return query args + metadata display settings.
         *
         * @param string $order_by Sanitized sort key.
         * @param int    $limit    Sanitized user count limit.
         * @return array Array containing `query` (`WP_User_Query`), `meta_key`, `meta_format`, and `title_suggested`.
         */
        public static function query_users($order_by, $limit)
        {
            $meta_format = '';
            $title_suggested = __('Users with most topics', 'bbpress-wp-tweaks');
            $meta_key = 'wp__bbp_topic_count';

            // Minute fallback in case MINUTE_IN_SECONDS is ever undefined in an unusual test harness.
            $minute = defined('MINUTE_IN_SECONDS') ? MINUTE_IN_SECONDS : 60;

            switch ($order_by)
            {
                case 'replies':
                    $query_args = array(
                        'orderby'  => 'meta_value_num',
                        'meta_key' => 'wp__bbp_reply_count',
                        'order'    => 'DESC',
                        'number'   => $limit,
                    );
                    $meta_key = 'wp__bbp_reply_count';
                    $meta_format = __('%d replies', 'bbpress-wp-tweaks');
                    $title_suggested = __('Users with most replies', 'bbpress-wp-tweaks');
                    break;

                case 'active':
                    $query_args = array(
                        'orderby'  => 'meta_value_num',
                        'meta_key' => BbpressWpTweaks::KEY_LAST_LOGIN,
                        'order'    => 'DESC',
                        'number'   => $limit,
                    );
                    $meta_key = BbpressWpTweaks::KEY_LAST_LOGIN;
                    $title_suggested = __('Active users', 'bbpress-wp-tweaks');
                    break;

                case 'online':
                    $query_args = array(
                        'orderby'      => 'meta_value_num',
                        'meta_key'     => BbpressWpTweaks::KEY_LAST_LOGIN,
                        'meta_value'   => time() - (30 * $minute),
                        'meta_compare' => '>',
                        'order'        => 'DESC',
                        'number'       => $limit,
                    );
                    $meta_key = BbpressWpTweaks::KEY_LAST_LOGIN;
                    $title_suggested = __('Online users', 'bbpress-wp-tweaks');
                    break;

                case 'new':
                    $query_args = array(
                        'orderby' => 'user_registered',
                        'order'   => 'DESC',
                        'number'  => $limit,
                    );
                    $meta_key = 'user_registered';
                    $title_suggested = __('New users', 'bbpress-wp-tweaks');
                    break;

                case 'old':
                    $query_args = array(
                        'orderby' => 'user_registered',
                        'order'   => 'ASC',
                        'number'  => $limit,
                    );
                    $meta_key = 'user_registered';
                    $title_suggested = __('Old users', 'bbpress-wp-tweaks');
                    break;

                case 'topics':
                default:
                    $query_args = array(
                        'orderby'  => 'meta_value_num',
                        'meta_key' => 'wp__bbp_topic_count',
                        'order'    => 'DESC',
                        'number'   => $limit,
                    );
                    $meta_key = 'wp__bbp_topic_count';
                    $meta_format = __('%d topics', 'bbpress-wp-tweaks');
                    $title_suggested = __('Users with most topics', 'bbpress-wp-tweaks');
                    break;
            }

            $user_query = new WP_User_Query($query_args);

            return array(
                'query'           => $user_query,
                'meta_key'        => $meta_key,
                'meta_format'     => $meta_format,
                'title_suggested' => $title_suggested,
            );
        }

        /**
         * Render the complete HTML output for either a classic widget or a block.
         *
         * Returns an empty string when bbPress is inactive or when no users match,
         * preserving the classic widget's behavior of not rendering empty containers.
         *
         * @param array  $raw_options  Unvalidated options (`title`, `order_by`, `limit`).
         * @param string $before_html  Opening wrapper markup (e.g. `$args['before_widget']` or block wrapper).
         * @param string $after_html   Closing wrapper markup (e.g. `$args['after_widget']` or block wrapper).
         * @param string $before_title Opening title markup (e.g. `$args['before_title']` or `<h3>`).
         * @param string $after_title  Closing title markup (e.g. `$args['after_title']` or `</h3>`).
         * @return string HTML output string.
         */
        public static function render_users_markup(
                $raw_options,
                $before_html = '',
                $after_html = '',
                $before_title = '',
                $after_title = ''
        )
        {
            if (!BbpressWpTweaks::is_bbp_active())
            {
                return '';
            }

            $options = self::sanitize_options($raw_options);
            $data = self::query_users($options['order_by'], $options['limit']);

            /** @var WP_User_Query $user_query */
            $user_query = $data['query'];
            $meta_key = $data['meta_key'];
            $meta_format = $data['meta_format'];
            $title_suggested = $data['title_suggested'];

            $results = $user_query->get_results();
            if (empty($results) || !is_array($results))
            {
                return '';
            }

            // Default heading tags when rendered outside a sidebar widget wrapper.
            if ('' === $before_title && '' === $after_title)
            {
                $before_title = '<h2 class="widget-title wp-block-heading">';
                $after_title = '</h2>';
            }

            $list_html = '<ul class="bbwptw-users">';

            foreach ($results as $user)
            {
                // Safely read user property or meta value without triggering dynamic/missing property warnings.
                $raw_val = isset($user->{$meta_key}) ? $user->{$meta_key} : '';

                if (BbpressWpTweaks::KEY_LAST_LOGIN === $meta_key)
                {
                    $timestamp = is_numeric($raw_val) ? (int) $raw_val : 0;
                    if ($timestamp > 0)
                    {
                        $diff = human_time_diff($timestamp);
                        $count = sprintf(__('%s ago', 'bbpress-wp-tweaks'), $diff);
                    }
                    else
                    {
                        $count = __('Never', 'bbpress-wp-tweaks');
                    }
                }
                elseif ('user_registered' === $meta_key)
                {
                    $timestamp = !empty($raw_val) ? strtotime($raw_val) : false;
                    if (false !== $timestamp && $timestamp > 0)
                    {
                        $diff = human_time_diff($timestamp);
                        $count = sprintf(__('%s ago', 'bbpress-wp-tweaks'), $diff);
                    }
                    else
                    {
                        $count = '';
                    }
                }
                else
                {
                    $numeric_val = is_numeric($raw_val) ? (int) $raw_val : 0;
                    $count = !empty($meta_format) ? sprintf($meta_format, $numeric_val) : (string) $numeric_val;
                }

                $profile_link = function_exists('bbp_get_user_profile_link') ? bbp_get_user_profile_link($user->ID) : '<a href="' . esc_url(get_author_posts_url($user->ID)) . '">' . esc_html($user->display_name) . '</a>';

                $list_html .= '<li>'
                        . $profile_link
                        . '<span class="bbwptw-users-count">' . esc_html($count) . '</span>'
                        . '</li>';
            }

            $list_html .= '</ul>';

            $raw_title = ('' === $options['title']) ? $title_suggested : $options['title'];

            /**
             * Filter the displayed title for the bbPress Users widget/block.
             *
             * @param string $raw_title Title text before sanitization.
             * @param array  $options   Normalized widget/block options.
             */
            $title = apply_filters('widget_title', $raw_title, $options);

            $output = $before_html;

            if (!empty($title))
            {
                $output .= $before_title . esc_html($title) . $after_title;
            }

            $output .= $list_html;
            $output .= $after_html;

            // Output inline CSS once per request, matching the classic widget.
            if (method_exists('BbpressWpTweaks', 'css_once_users_widget'))
            {
                $output .= BbpressWpTweaks::css_once_users_widget();
            }

            return $output;
        }
    }

// Start this plugin once all other plugins are fully loaded
//add_action('after_setup_theme', create_function('', 'global $BbpressWpTweaks; $BbpressWpTweaks = new BbpressWpTweaks();'));
    add_action('after_setup_theme', array('BbpressWpTweaks', 'instance'));

// plugin uninstallation
    register_uninstall_hook(__FILE__, array('BbpressWpTweaks', 'uninstall'));
} // class_exists