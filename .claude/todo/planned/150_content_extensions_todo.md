# Content extensions - todo

- [ ] [P150] The content extension list read from `plugins.djebel-static-content.content.file_ext`
  is trimmed but not lowercased (`plugin.php:439-442`), and `loadContentFile()` takes a passed
  extension as it is (`plugin.php:357-358`). A site that lists `PHP` there gets its `.PHP` pages
  read as text by the `=== 'php'` check, so their source goes out. Lowercasing each entry with
  `Dj_App_File_Util::normalizeExt()` fixes the check; on a case-sensitive disk the lowercase
  candidate would then no longer find a file named `.PHP`, so the sites' settings are checked
  first. Found: read, 2026-12-15.
