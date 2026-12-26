<?php
/**
 * Unit tests for Djebel_Plugin_Static_Content. The framework + plugin are loaded by the
 * shared test bootstrap — this file loads nothing.
 */

use PHPUnit\Framework\TestCase;

class Djebel_Plugin_Static_Content_Test extends TestCase
{
    private $plugin_obj;
    private $test_dir = '';
    private $build_count = 0;

    protected function setUp(): void
    {
        $this->plugin_obj = Djebel_Plugin_Static_Content::getInstance();
    }

    /**
     * Each test registers exactly one web path filter, so exactly one removal succeeds.
     * The hook registry is global, and a filter left behind would decide the web path
     * for every test that runs later.
     */
    protected function tearDown(): void
    {
        $sub_path_removed = Dj_App_Hooks::removeFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);
        $root_removed = Dj_App_Hooks::removeFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterRootWebPath']);

        $this->assertTrue($sub_path_removed || $root_removed, 'No web path filter was left to remove');
    }

    /**
     * A site served from a sub-path, such as a dev copy.
     * @param string $web_path
     * @return string
     */
    public static function filterSubPathWebPath($web_path)
    {
        return '/projects/my-site';
    }

    /**
     * A site served from the domain root, where detection answers '/'.
     * @param string $web_path
     * @return string
     */
    public static function filterRootWebPath($web_path)
    {
        return '/';
    }

    /**
     * Stands in for a site's cached collection: each key is a hash a page can ask for, and each
     * record names the file to open.
     * @param array $records
     * @return array
     */
    public static function filterCachedRecords($records)
    {
        $data_dir = __DIR__ . '/data/single_post';

        $records = [
            'abc123def456' => [ 'file' => $data_dir . '/front_matter_hash.md', ],
            'fedcba654321' => [ 'file' => $data_dir . '/file_name-dj-fedcba654321.md', ],
            'f00d1234abcd' => [ 'file' => $data_dir . '/front_matter_hash.md', ],
            'documentation' => [ 'file' => $data_dir . '/documentation.txt', ],
            '0e2222222222' => [ 'file' => $data_dir . '/zero_e_hash.md', ],
            'introduction' => [ 'file' => $data_dir . '/introduction.md', ],
            'a1b2c3d4e5f6' => [ 'file' => $data_dir . '/array_hash.md', ],
            '333333333333' => [ 'file' => $data_dir . '/all_ids.md', ],
            '222222222222' => [ 'file' => $data_dir . '/all_ids.md', ],
            '555555555555' => [ 'file' => $data_dir . '/hash_and_id.md', ],
            '444444444444' => [ 'file' => $data_dir . '/hash_and_id.md', ],
        ];

        return $records;
    }

    /**
     * Stands in for the markdown plugin, which this suite does not load: the whole file is the
     * content, and the id and status lines are the only front matter read.
     * @param string $content
     * @param array $ctx
     * @return Dj_App_Result
     */
    public static function filterParseFrontMatter($content, $ctx = [])
    {
        $res_obj = new Dj_App_Result();
        $read_res = Dj_App_File_Util::read($ctx['file']);
        $meta = [];
        $matches = [];

        // A line that is only an id or status field, the value optionally in [brackets], which front
        // matter parsing turns into an array. Matches "hash: abc123" and "id: [abc]", not "a hash: abc".
        if (preg_match_all('/^(hash_id|hash|id|status):\s*(\[?)(\w+)\]?\s*$/m', $read_res->output, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $id_line) {
                $field_name = $id_line[1];
                $meta[$field_name] = empty($id_line[2]) ? $id_line[3] : [ $id_line[3], ];
            }
        }

        $res_obj->meta = $meta;
        $res_obj->content = $read_res->output;
        $res_obj->status(true);

        return $res_obj;
    }

    /**
     * Stands in for a markdown plugin that could not read the front matter: it reports an error and
     * no status at all.
     * @param string $content
     * @param array $ctx
     * @return Dj_App_Result
     */
    public static function filterBrokenFrontMatter($content, $ctx = [])
    {
        $res_obj = new Dj_App_Result();
        $res_obj->meta = [];
        $res_obj->msg('The front matter could not be read');

        return $res_obj;
    }

    /**
     * Points the collection scan at the committed posts.
     * @param array $scan_dirs
     * @return array
     */
    public static function filterScanDirs($scan_dirs)
    {
        $scan_dirs = [ __DIR__ . '/data/single_post', ];

        return $scan_dirs;
    }

    /**
     * Points the site content dir at the committed pages.
     * @param string $site_content_dir
     * @return string
     */
    public static function filterSiteContentDir($site_content_dir)
    {
        $site_content_dir = __DIR__ . '/data/site_content';

        return $site_content_dir;
    }

    /**
     * A public page lookup uses the configured directory and directory index fallback, and hands
     * over only a published page: not a draft, nor any page whose front matter nobody can read.
     */
    public function testResolvePageFile()
    {
        try {
            $options_obj = Dj_App_Options::getInstance();
            $saved_options = $options_obj->getAll();
            Dj_App_Hooks::addFilter('app.core.request.web_path', [static::class, 'filterRootWebPath']);
            Dj_App_Hooks::addFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);

            $ctx = [ 'page_slug' => 'guide', ];
            $filter = 'app.plugin.static_content.page_file';
            $unread = Dj_App_Hooks::applyFilter($filter, [], $ctx);
            $this->assertEmpty($unread, 'no parser is there to rule out a draft');

            Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);
            $match = Dj_App_Hooks::applyFilter($filter, [], $ctx);
            $this->assertSame(__DIR__ . '/data/site_content/guide/index.md', $match['file']);
            $this->assertSame('md', $match['ext']);

            $existing = [ 'file' => 'preferred.md', 'ext' => 'md', ];
            $selected = Dj_App_Hooks::applyFilter($filter, $existing, $ctx);
            $this->assertSame($existing, $selected);

            $refused_slugs = [ 'missing', 'draft_page', '../single_post/introduction', [ 'guide', ], '', ];

            foreach ($refused_slugs as $slug) {
                $input = [ 'page_slug' => $slug, ];
                $refused = Dj_App_Hooks::applyFilter($filter, [], $input);
                $this->assertEmpty($refused);
            }

            $is_parser_swapped = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);
            Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterBrokenFrontMatter']);
            $unparsed = Dj_App_Hooks::applyFilter($filter, [], $ctx);
            $is_broken_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterBrokenFrontMatter']);
            Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);
            $this->assertTrue($is_parser_swapped);
            $this->assertTrue($is_broken_removed);
            $this->assertEmpty($unparsed, 'front matter the parser could not read');

            $settings = [ 'site_content_enabled' => 0, ];
            $options = [ 'plugins' => [ 'djebel_static_content' => $settings, ], ];
            $options_obj->setData($options);
            $disabled = Dj_App_Hooks::applyFilter($filter, [], $ctx);
            $this->assertEmpty($disabled);
        } finally {
            $options_obj->setData($saved_options);
            $is_dir_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);
            $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);
            $this->assertTrue($is_dir_removed);
            $this->assertTrue($is_parser_removed);
        }
    }

    /**
     * Pins that a page which is a link to a file outside the content folder is never handed over:
     * the lookup finds the link, and a caller could print the file it points at. The plugin keeps
     * the content folder of its first lookup, so the link is made in the folder every test shares,
     * and removed again.
     */
    public function testResolvePageFileRefusesALinkOutside()
    {
        $link_file = __DIR__ . '/data/site_content/link_to_outside.md';

        try {
            Dj_App_Hooks::addFilter('app.core.request.web_path', [static::class, 'filterRootWebPath']);
            Dj_App_Hooks::addFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);
            Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);

            $is_linked = symlink('../site_content_old/page.md', $link_file);
            $this->assertTrue($is_linked);

            $ctx = [ 'page_slug' => 'link_to_outside', ];
            $page_rec = Dj_App_Hooks::applyFilter('app.plugin.static_content.page_file', [], $ctx);
            $this->assertEmpty($page_rec);
        } finally {
            $is_dir_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);
            $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);
            $delete_res = Dj_App_File_Util::delete($link_file);
            $this->assertTrue($is_dir_removed && $is_parser_removed);
            $this->assertTrue($delete_res->isSuccess());
        }
    }

    /**
     * Pins that only a file inside the content folders is opened. The folder beside site_content
     * shares the start of its name, which a compare without the slash would let through.
     */
    public function testGetRealContentFile()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', [static::class, 'filterRootWebPath']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);

        $data_dir = __DIR__ . '/data';
        $inside_file = $this->plugin_obj->getRealContentFile($data_dir . '/site_content/../site_content/draft_page.md');
        $neighbor_file = $this->plugin_obj->getRealContentFile($data_dir . '/site_content_old/page.md');
        $outside_file = $this->plugin_obj->getRealContentFile($data_dir . '/single_post/introduction.md');
        $missing_file = $this->plugin_obj->getRealContentFile($data_dir . '/site_content/missing.md');
        $is_dir_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);

        $this->assertTrue($is_dir_removed, 'the site content dir listener came off');
        $this->assertSame($data_dir . '/site_content/draft_page.md', $inside_file);
        $this->assertFileExists($data_dir . '/site_content_old/page.md');
        $this->assertEmpty($neighbor_file, 'a folder whose name only starts the same is outside');
        $this->assertEmpty($outside_file);
        $this->assertEmpty($missing_file);
    }

    /**
     * Pins that a content file whose extension is written in capitals still runs as PHP. Read as
     * text instead, its source would go out to the visitor.
     */
    public function testLoadContentFileRunsAnUpperCasePhpFile()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterRootWebPath']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.site_content_dir', ['Djebel_Plugin_Static_Content_Test', 'filterSiteContentDir']);

        $load_params = [
            'file' => __DIR__ . '/data/site_content/page.PHP',
        ];

        $content = $this->plugin_obj->loadContentFile($load_params);
        $is_dir_filter_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.site_content_dir', ['Djebel_Plugin_Static_Content_Test', 'filterSiteContentDir']);

        $this->assertTrue($is_dir_filter_removed, 'the site content dir listener came off');
        $this->assertStringContainsString('PAGE RAN', $content, 'the file ran');
        $this->assertStringNotContainsString('<?php', $content, 'its source did not go out');
    }

    /**
     * Pins that a draft page has no content to show, whoever knows its address, while a published
     * page and one that names no status keep theirs.
     */
    public function testLoadContentFileSkipsADraftPage()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', [static::class, 'filterRootWebPath']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);
        Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);

        $data_dir = __DIR__ . '/data/site_content';

        try {
            $draft_params = [ 'file' => $data_dir . '/draft_page.md', ];
            $draft_content = $this->plugin_obj->loadContentFile($draft_params);

            $published_params = [ 'file' => $data_dir . '/published_page.md', ];
            $published_content = $this->plugin_obj->loadContentFile($published_params);

            $no_status_params = [ 'file' => $data_dir . '/no_status_page.md', ];
            $no_status_content = $this->plugin_obj->loadContentFile($no_status_params);
        } finally {
            $is_dir_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);
            $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', [static::class, 'filterParseFrontMatter']);
        }

        $this->assertTrue($is_dir_removed, 'the site content dir listener came off');
        $this->assertTrue($is_parser_removed, 'the front matter listener came off');
        $this->assertEmpty($draft_content, 'a draft is not shown');
        $this->assertStringContainsString('Text of the published page.', $published_content);
        $this->assertStringContainsString('Text of the page with no status.', $no_status_content);
    }

    /**
     * Renders the single-post page for one hash, with the listeners in place only for the call.
     * The web path filter stays, for tearDown to take off.
     * @param string|array $hash_id
     * @return string
     */
    public function renderPostByHash($hash_id)
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterRootWebPath']);
        Dj_App_Hooks::addFilter('app.cache.pre_get.data', ['Djebel_Plugin_Static_Content_Test', 'filterCachedRecords']);
        Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', ['Djebel_Plugin_Static_Content_Test', 'filterParseFrontMatter']);

        $req_obj = Dj_App_Request::getInstance();

        try {
            $saved_plugin_params = $req_obj->get('djebel_plugin_static_content_data', []);
            $plugin_params = [ 'hash_id' => $hash_id, ];
            $req_obj->set('djebel_plugin_static_content_data', $plugin_params);

            $render_params = [ 'content_id' => 'blog', ];
            $html = $this->plugin_obj->renderSingleContent($render_params);
        } finally {
            $req_obj->set('djebel_plugin_static_content_data', $saved_plugin_params);
            $is_cache_removed = Dj_App_Hooks::removeFilter('app.cache.pre_get.data', ['Djebel_Plugin_Static_Content_Test', 'filterCachedRecords']);
            $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', ['Djebel_Plugin_Static_Content_Test', 'filterParseFrontMatter']);
        }

        $this->assertTrue($is_cache_removed, 'the cache listener came off');
        $this->assertTrue($is_parser_removed, 'the front matter listener came off');

        return $html;
    }

    /**
     * Pins the normal case: a post that carries the requested hash in its front matter opens.
     */
    public function testRenderSingleContentOpensAPostWithTheHashInFrontMatter()
    {
        $html = $this->renderPostByHash('abc123def456');

        $this->assertStringContainsString('Text of the post with a front matter hash.', $html);
    }

    /**
     * Pins the other place a post may carry its hash: the -dj- marker in its file name.
     */
    public function testRenderSingleContentOpensAPostWithTheHashInItsName()
    {
        $html = $this->renderPostByHash('fedcba654321');

        $this->assertStringContainsString('Text of the post with a file name hash.', $html);
    }

    /**
     * Pins that a record cannot open a post under a hash the post doesn't carry.
     */
    public function testRenderSingleContentRefusesAFileCarryingAnotherHash()
    {
        $html = $this->renderPostByHash('f00d1234abcd');

        $this->assertStringNotContainsString('Text of the post with a front matter hash.', $html);
        $this->assertStringStartsWith('<!--', $html);
    }

    /**
     * Pins that the slug a file name gives doesn't count as a hash, even when the slug is the very
     * value that was asked for.
     */
    public function testRenderSingleContentRefusesAFileCarryingNoHash()
    {
        $html = $this->renderPostByHash('documentation');

        $this->assertStringNotContainsString('Text of a file that is not a post.', $html);
        $this->assertStringStartsWith('<!--', $html);
    }

    /**
     * Pins the comparison as text: 0e1111111111 and 0e2222222222 are different hashes, though PHP's
     * == reads both as the number zero.
     */
    public function testRenderSingleContentComparesHashesAsText()
    {
        $html = $this->renderPostByHash('0e2222222222');

        $this->assertStringNotContainsString('Text of the post whose hash reads as a number.', $html);
        $this->assertStringStartsWith('<!--', $html);
    }

    /**
     * Pins that only text can name a post: a request parameter can hold an array, and the page
     * answers with its no-post comment instead of failing.
     */
    public function testRenderSingleContentRefusesAHashThatIsNotText()
    {
        $hash_id_list = [ 'abc123def456', ];
        $html = $this->renderPostByHash($hash_id_list);

        $this->assertStringNotContainsString('Text of the post with a front matter hash.', $html);
        $this->assertStringStartsWith('<!--', $html);
    }

    /**
     * Pins that a list in a post's hash field counts as no hash: only text can be a hash.
     */
    public function testRenderSingleContentRefusesAFileWhoseHashIsAList()
    {
        $html = $this->renderPostByHash('a1b2c3d4e5f6');

        $this->assertStringNotContainsString('Text of the post whose hash is a list.', $html);
        $this->assertStringStartsWith('<!--', $html);
    }

    /**
     * Pins hash_id as the field that names a post carrying several id fields.
     */
    public function testRenderSingleContentOpensAPostByItsHashId()
    {
        $html = $this->renderPostByHash('333333333333');

        $this->assertStringContainsString('Text of the post with every id field.', $html);
    }

    /**
     * Pins that the fields behind hash_id don't name the post as well.
     */
    public function testRenderSingleContentRefusesAHashBehindAHashId()
    {
        $html = $this->renderPostByHash('222222222222');

        $this->assertStringNotContainsString('Text of the post with every id field.', $html);
        $this->assertStringStartsWith('<!--', $html);
    }

    /**
     * Pins hash ahead of id on a post with no hash_id.
     */
    public function testRenderSingleContentOpensAPostByItsHashBeforeItsId()
    {
        $html = $this->renderPostByHash('555555555555');

        $this->assertStringContainsString('Text of the post with a hash and an id.', $html);
    }

    /**
     * Pins that an id behind a hash doesn't name the post as well.
     */
    public function testRenderSingleContentRefusesAnIdBehindAHash()
    {
        $html = $this->renderPostByHash('444444444444');

        $this->assertStringNotContainsString('Text of the post with a hash and an id.', $html);
        $this->assertStringStartsWith('<!--', $html);
    }

    /**
     * Pins that the loader compares no hash in a slug-mode collection, which has none to compare.
     */
    public function testRenderSingleContentOpensASlugModePost()
    {
        $options_obj = Dj_App_Options::getInstance();

        try {
            $options_data = $options_obj->toArray();
            $slug_options_data = $options_data;
            $slug_options_data['plugins']['djebel_static_content']['blog']['use_content_slugs'] = 1;
            $options_obj->setData($slug_options_data);

            $html = $this->renderPostByHash('introduction');
        } finally {
            $options_obj->setData($options_data);
        }

        $this->assertStringContainsString('Text of the post with no hash.', $html);
    }

    /**
     * Calls one plugin method over the committed posts, with the cache off and the scan listeners
     * in place only for the call. The web path filter stays, for tearDown to take off.
     * @param string $method_name
     * @param array $call_args
     * @return mixed what the method returned
     */
    public function callOverCommittedPosts($method_name, $call_args)
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterRootWebPath']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.scan_dirs', ['Djebel_Plugin_Static_Content_Test', 'filterScanDirs']);
        Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', ['Djebel_Plugin_Static_Content_Test', 'filterParseFrontMatter']);

        $req_obj = Dj_App_Request::getInstance();

        try {
            $saved_cache_param = $req_obj->get('dj_cache');
            $req_obj->set('dj_cache', '0');

            $result = call_user_func_array([$this->plugin_obj, $method_name], $call_args);
        } finally {
            $req_obj->set('dj_cache', $saved_cache_param);
            $is_scan_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.scan_dirs', ['Djebel_Plugin_Static_Content_Test', 'filterScanDirs']);
            $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', ['Djebel_Plugin_Static_Content_Test', 'filterParseFrontMatter']);
        }

        $this->assertTrue($is_scan_removed, 'the scan listener came off');
        $this->assertTrue($is_parser_removed, 'the front matter listener came off');

        return $result;
    }

    /**
     * Pins that only a page asking for one hash is checked: the collection scan asks for none, so
     * a post with no hash stays listed under its slug, and so does one whose hash field is a list.
     * The digits, dashes and underscores a file name starts with stay out of that slug.
     */
    public function testGetContentDataListsAPostCarryingNoHash()
    {
        $data_params = [ 'content_id' => 'blog', ];
        $call_args = [ $data_params, ];
        $content_data = $this->callOverCommittedPosts('getContentData', $call_args);

        $this->assertArrayHasKey('abc123def456', $content_data);
        $this->assertArrayHasKey('introduction', $content_data);
        $this->assertArrayHasKey('array-hash', $content_data);
        $this->assertArrayHasKey('numbered-post', $content_data);
    }

    /**
     * Points the theme lookup at the committed sample theme.
     * @param string $themes_dir
     * @return string
     */
    public static function filterThemesDir($themes_dir)
    {
        $themes_dir = __DIR__ . '/data/themes';

        return $themes_dir;
    }

    /**
     * @param string $theme_id
     * @return string
     */
    public static function filterCurrentTheme($theme_id)
    {
        return 'sample';
    }

    /**
     * Pins the whole list of addresses: published pages, an index file under its folder's name, the
     * posts under the prefix that the page's shortcode gives, and a theme's page only when it shows
     * a collection. A draft, a post with no hash and a shortcode in a code sample are left out.
     */
    public function testAddPublishedUrlsListsWhatAVisitorCanOpen()
    {
        Dj_App_Hooks::addFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);
        Dj_App_Hooks::addFilter('app.themes.themes_dir', [static::class, 'filterThemesDir']);
        Dj_App_Hooks::addFilter('app.themes.current_theme', [static::class, 'filterCurrentTheme']);

        $earlier_rec = [ 'url' => '/shop', 'title' => 'Shop', 'type' => 'page', ];
        $earlier_recs = [ $earlier_rec, ];
        $call_args = [ $earlier_recs, ];

        try {
            $published_recs = $this->callOverCommittedPosts('addPublishedUrls', $call_args);
        } finally {
            $is_dir_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);
            $is_themes_removed = Dj_App_Hooks::removeFilter('app.themes.themes_dir', [static::class, 'filterThemesDir']);
            $is_theme_removed = Dj_App_Hooks::removeFilter('app.themes.current_theme', [static::class, 'filterCurrentTheme']);
        }

        $this->assertTrue($is_dir_removed && $is_themes_removed && $is_theme_removed);
        $this->assertSame($earlier_rec, $published_recs[0], 'an earlier listener keeps its address');
        $this->assertSame('/', $published_recs[1]['url'], 'the home page leads the pages');

        $types = [];

        foreach ($published_recs as $published_rec) {
            $this->assertNotEmpty($published_rec['title'], $published_rec['url']);
            $url = $published_rec['url'];
            $this->assertArrayNotHasKey($url, $types, 'each address is there once');
            $types[$url] = $published_rec['type'];
        }

        $this->assertSame('page', $types['/published_page']);
        $this->assertSame('page', $types['/no_status_page']);
        $this->assertSame('page', $types['/guide']);
        $this->assertSame('page', $types['/guide/articles']);
        $this->assertSame('page', $types['/latest_news']);
        $this->assertArrayNotHasKey('/draft_page', $types);
        $this->assertArrayNotHasKey('/guide/index', $types);
        $this->assertArrayNotHasKey('/unused', $types);

        $urls = array_keys($types);
        $all_urls = implode("\n", $urls);

        $this->assertStringContainsString('/guide/articles/front-matter-hash-dj-abc123def456', $all_urls);
        $this->assertStringContainsString('/news/front-matter-hash-dj-abc123def456', $all_urls);
        $this->assertStringNotContainsString('introduction', $all_urls, 'a post with no hash has no page');
        $this->assertStringNotContainsString('sample', $all_urls, 'a code sample shows no collection');
    }

    /**
     * Pins that no Markdown page is listed when nothing can read its front matter: it may be a draft.
     */
    public function testGetPublishedPagesNeedsAParser()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', [static::class, 'filterRootWebPath']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);

        $page_recs = $this->plugin_obj->getPublishedPages();
        $is_dir_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.site_content_dir', [static::class, 'filterSiteContentDir']);

        $this->assertTrue($is_dir_removed);
        $this->assertEmpty($page_recs);
    }

    /**
     * Pins that only a post with a hash gets a link, since a post without one has no page to open.
     */
    public function testGetContentDataGivesAPostWithNoHashNoUrl()
    {
        $data_params = [ 'content_id' => 'blog', ];
        $call_args = [ $data_params, ];
        $content_data = $this->callOverCommittedPosts('getContentData', $call_args);

        $this->assertEmpty($content_data['introduction']['url']);
        $this->assertStringContainsString('-dj-abc123def456', $content_data['abc123def456']['url']);
    }

    /**
     * Pins that a slug-mode collection, whose posts carry no hash by design, keeps its links.
     */
    public function testGetContentDataKeepsTheUrlInSlugMode()
    {
        $options_obj = Dj_App_Options::getInstance();

        try {
            $options_data = $options_obj->toArray();
            $slug_options_data = $options_data;
            $slug_options_data['plugins']['djebel_static_content']['blog']['use_content_slugs'] = 1;
            $options_obj->setData($slug_options_data);

            $data_params = [ 'content_id' => 'blog', ];
            $call_args = [ $data_params, ];
            $content_data = $this->callOverCommittedPosts('getContentData', $call_args);
        } finally {
            $options_obj->setData($options_data);
        }

        $this->assertNotEmpty($content_data['introduction']['url']);
    }

    /**
     * The listeners of the cache test: posts and cache both in the test's own dir.
     * @param array $scan_dirs
     * @return array
     */
    public function filterTestScanDirs($scan_dirs)
    {
        $scan_dirs = [ $this->test_dir . '/posts', ];

        return $scan_dirs;
    }

    /**
     * @param string $cache_dir
     * @return string
     */
    public function filterTestCacheDir($cache_dir)
    {
        $cache_dir = $this->test_dir . '/cache';

        return $cache_dir;
    }

    /**
     * Counts how often the list is built: the filter runs only then, never on a cached one.
     * @param array $content_data
     * @return array
     */
    public function filterCountedData($content_data)
    {
        $this->build_count++;

        return $content_data;
    }

    /**
     * Pins that a listing follows its files while the cache is on: a post in a sub-dir that was
     * edited, one that was added and one that was deleted all show on the next visit. While nothing
     * changed the list is not built again.
     */
    public function testGetContentDataFollowsTheFiles()
    {
        $dir_params = [ 'prefix' => 'djebel_static_content_test', 'ext' => '', ];
        $this->test_dir = Dj_App_File_Util::generateTempFile($dir_params);
        $first_file = $this->test_dir . '/posts/2026/12/first.md';
        $second_file = $this->test_dir . '/posts/2026/12/second.md';

        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterRootWebPath']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.scan_dirs', [$this, 'filterTestScanDirs']);
        Dj_App_Hooks::addFilter('app.cache.dir', [$this, 'filterTestCacheDir']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.data', [$this, 'filterCountedData']);
        Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', ['Djebel_Plugin_Static_Content_Test', 'filterParseFrontMatter']);

        $data_params = [ 'content_id' => 'blog', ];
        $hashes = [];

        try {
            $first_write = Dj_App_File_Util::write($first_file, "hash: aaaaaaaaaaaa\n");
            $content_data = $this->plugin_obj->getContentData($data_params);
            $hashes['start'] = array_keys($content_data);

            $content_data = $this->plugin_obj->getContentData($data_params);
            $hashes['nothing changed'] = array_keys($content_data);
            $unchanged_build_count = $this->build_count;

            $edited_write = Dj_App_File_Util::write($first_file, "hash: dddddddddddd\nЕдин ред повече\n");
            $content_data = $this->plugin_obj->getContentData($data_params);
            $hashes['edited'] = array_keys($content_data);

            $second_write = Dj_App_File_Util::write($second_file, "hash: eeeeeeeeeeee\n");
            $content_data = $this->plugin_obj->getContentData($data_params);
            $hashes['added'] = array_keys($content_data);

            $delete_res_obj = Dj_App_File_Util::delete($first_file);
            $content_data = $this->plugin_obj->getContentData($data_params);
            $hashes['deleted'] = array_keys($content_data);
        } finally {
            $is_scan_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.scan_dirs', [$this, 'filterTestScanDirs']);
            $is_cache_removed = Dj_App_Hooks::removeFilter('app.cache.dir', [$this, 'filterTestCacheDir']);
            $is_count_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.data', [$this, 'filterCountedData']);
            $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', ['Djebel_Plugin_Static_Content_Test', 'filterParseFrontMatter']);
            $rmdir_res_obj = Dj_App_File_Util::rmdir($this->test_dir);
        }

        $this->assertTrue($is_scan_removed, 'the scan listener came off');
        $this->assertTrue($is_cache_removed, 'the cache dir listener came off');
        $this->assertTrue($is_parser_removed, 'the front matter listener came off');
        $this->assertTrue($rmdir_res_obj->isSuccess(), 'the test dir is removed');
        $this->assertTrue($first_write->isSuccess(), 'the first post was written');
        $this->assertTrue($is_count_removed, 'the count listener came off');
        $this->assertSame(1, $unchanged_build_count, 'two visits with nothing changed build the list once');
        $this->assertTrue($edited_write->isSuccess(), 'the first post was edited');
        $this->assertTrue($second_write->isSuccess(), 'the second post was written');
        $this->assertTrue($delete_res_obj->isSuccess(), 'the first post was deleted');

        sort($hashes['added']);

        $expected_hashes = [
            'start' => [ 'aaaaaaaaaaaa', ],
            'nothing changed' => [ 'aaaaaaaaaaaa', ],
            'edited' => [ 'dddddddddddd', ],
            'added' => [ 'dddddddddddd', 'eeeeeeeeeeee', ],
            'deleted' => [ 'eeeeeeeeeeee', ],
        ];

        $this->assertSame($expected_hashes, $hashes);
    }

    /**
     * Pins both things the content guide promises for a post with no hash: it is listed with no
     * link, and the scan logs a warning naming its file, which is how its author finds out why.
     * The warning goes to a log file of this test's own, so the site's app log is never written.
     */
    public function testGetContentDataListsAPostWithNoHashWithoutALink()
    {
        $original_log_file = Dj_App_Log::file();
        $temp_file_params = [ 'prefix' => 'dj_static_content_test', 'ext' => 'log', ];
        $test_log_file = Dj_App_File_Util::generateTempFile($temp_file_params);

        try {
            $active_log_file = Dj_App_Log::file($test_log_file);

            $data_params = [ 'content_id' => 'blog', ];
            $call_args = [ $data_params, ];
            $content_data = $this->callOverCommittedPosts('getContentData', $call_args);
            $log_read_res_obj = Dj_App_File_Util::read($test_log_file);
        } finally {
            $restored_log_file = Dj_App_Log::file($original_log_file);
            $log_delete_res_obj = Dj_App_File_Util::delete($test_log_file);
        }

        $this->assertSame($test_log_file, $active_log_file, 'the scan wrote to the test log');
        $this->assertSame($original_log_file, $restored_log_file, 'the app log was switched back');
        $this->assertTrue($log_delete_res_obj->isSuccess(), 'the test log file was removed');

        $this->assertArrayHasKey('introduction', $content_data);
        $this->assertArrayHasKey('abc123def456', $content_data);
        $this->assertEmpty($content_data['introduction']['url'], 'a post with no hash is listed with no link');
        $this->assertNotEmpty($content_data['abc123def456']['url'], 'a post with a hash keeps its link');

        $this->assertTrue($log_read_res_obj->isSuccess(), 'the warning was written to the test log');
        $this->assertStringContainsString('introduction.md', $log_read_res_obj->output);
        $this->assertStringNotContainsString('front_matter_hash.md', $log_read_res_obj->output);
    }

    /**
     * Pins that the listing shows a post with no hash by its title alone and still links the rest.
     */
    public function testRenderContentPrintsNoLinkForAPostWithNoHash()
    {
        $render_params = [ 'content_id' => 'blog', 'results_per_page' => 50, ];
        $call_args = [ $render_params, ];
        $html = $this->callOverCommittedPosts('renderContent', $call_args);

        $this->assertStringContainsString('-dj-abc123def456', $html);
        $this->assertStringContainsString('introduction', $html);
        $this->assertStringNotContainsString('-dj-introduction', $html);
    }

    /**
     * Pins the whole point of the method: a link and an image written from the site root
     * land inside the site when it runs under a sub-path.
     */
    public function testProcessSiteLinksAddsWebPathUnderSubPath()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);

        $content = "Write to [us](/contact).\n\n![Logo](/dj-content/files/images/logo.png)";
        $result = $this->plugin_obj->processSiteLinks($content);

        $expected = "Write to [us](/projects/my-site/contact).\n\n![Logo](/projects/my-site/dj-content/files/images/logo.png)";
        $this->assertEquals($expected, $result);
    }

    /**
     * Pins that a live site at the domain root gets its content back byte for byte, so
     * the method costs it nothing and changes nothing.
     */
    public function testProcessSiteLinksLeavesRootSiteUnchanged()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterRootWebPath']);

        $content = 'Write to [us](/contact).';
        $result = $this->plugin_obj->processSiteLinks($content);

        $this->assertEquals($content, $result);
    }

    /**
     * Pins that a protocol-relative link, which points off the site, keeps its double
     * slash instead of turning into a path under the site.
     */
    public function testProcessSiteLinksKeepsProtocolRelativeLinks()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);

        $content = 'A [library](//cdn.example.com/lib) and the [contact page](/contact).';
        $result = $this->plugin_obj->processSiteLinks($content);

        $expected = 'A [library](//cdn.example.com/lib) and the [contact page](/projects/my-site/contact).';
        $this->assertEquals($expected, $result);
    }

    /**
     * Pins that only site-root links change: absolute URLs, page-relative links and links
     * already written with the web path magic var come back as they were.
     */
    public function testProcessSiteLinksSkipsOtherLinks()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);

        $content = '[a](https://example.com/x) [b](page) [c](__SITE_WEB_PATH__/about) [d](#top)';
        $result = $this->plugin_obj->processSiteLinks($content);

        $this->assertEquals($content, $result);
    }

    /**
     * Pins that Cyrillic link text survives the rewrite whole, as the Bulgarian site's
     * closing line has it.
     */
    public function testProcessSiteLinksKeepsMultiByteText()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);

        $content = 'Ако имаш нужда от помощ, [пиши ми](/contact).';
        $result = $this->plugin_obj->processSiteLinks($content);

        $expected = 'Ако имаш нужда от помощ, [пиши ми](/projects/my-site/contact).';
        $this->assertEquals($expected, $result);
        $this->assertTrue(mb_check_encoding($result, 'UTF-8'));
    }

    /**
     * Pins that a featured image written as a site path loads under a sub-path, the same
     * way a link in the post does.
     */
    public function testGenerateFeaturedImageUrlAddsWebPathUnderSubPath()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);

        $url = $this->plugin_obj->generateFeaturedImageUrl('/dj-content/files/images/my-post.webp');

        $this->assertEquals('/projects/my-site/dj-content/files/images/my-post.webp', $url);
    }

    /**
     * Pins that a site at the domain root gets the path back as written.
     */
    public function testGenerateFeaturedImageUrlLeavesRootSitePath()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterRootWebPath']);

        $url = $this->plugin_obj->generateFeaturedImageUrl('/dj-content/files/images/my-post.webp');

        $this->assertEquals('/dj-content/files/images/my-post.webp', $url);
    }

    /**
     * Pins that an image hosted elsewhere keeps its URL, including the protocol-relative
     * form, even when the site runs under a sub-path.
     */
    public function testGenerateFeaturedImageUrlKeepsOtherHosts()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);

        $https_url = $this->plugin_obj->generateFeaturedImageUrl('https://cdn.example.com/my-post.webp');
        $protocol_relative_url = $this->plugin_obj->generateFeaturedImageUrl('//cdn.example.com/my-post.webp');

        $this->assertEquals('https://cdn.example.com/my-post.webp', $https_url);
        $this->assertEquals('//cdn.example.com/my-post.webp', $protocol_relative_url);
    }

    /**
     * Pins that a missing value and one written in [brackets], which front matter parsing
     * turns into an array, both mean no image rather than an error.
     */
    public function testGenerateFeaturedImageUrlSkipsEmptyAndArrayValues()
    {
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Static_Content_Test', 'filterSubPathWebPath']);

        $empty_url = $this->plugin_obj->generateFeaturedImageUrl('');
        $array_url = $this->plugin_obj->generateFeaturedImageUrl([ '/a.webp', '/b.webp', ]);

        $this->assertEmpty($empty_url);
        $this->assertEmpty($array_url);
    }
}
