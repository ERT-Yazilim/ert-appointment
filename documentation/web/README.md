# Website pages

Each `.html` file here is the complete content of one page on ertyazilim.com, as WordPress block markup. Page IDs and addresses are in `../pages.json`.

| File | Page | Source |
|---|---|---|
| `landing-en.html` | /en/plugins/ert-appointment/ | written by hand |
| `landing-tr.html` | /eklentiler/ert-appointment/ | written by hand |
| `user-guide-en.html` | /en/plugins/ert-appointment/user-guide/ | `../user-guide-en.md` |
| `user-guide-tr.html` | /eklentiler/ert-appointment/kilavuz/ | `../user-guide-tr.md` |
| `changelog-en.html` | /en/plugins/ert-appointment/changelog/ | `../changelog-en.md` |
| `changelog-tr.html` | /eklentiler/ert-appointment/degisiklikler/ | `../changelog-tr.md` |
| `privacy-en.html` | /en/plugins/ert-appointment/privacy/ | `../privacy-en.md` |
| `privacy-tr.html` | /eklentiler/ert-appointment/gizlilik/ | `../privacy-tr.md` |
| `terms-en.html` | /en/plugins/ert-appointment/terms/ | `../terms-en.md` |
| `terms-tr.html` | /eklentiler/ert-appointment/kosullar/ | `../terms-tr.md` |
| `support-en.html` | /en/plugins/ert-appointment/support/ | `../support-en.md` |
| `support-tr.html` | /eklentiler/ert-appointment/destek/ | `../support-tr.md` |

## Changing a page

1. Edit the Markdown file (or the landing page HTML), not the generated HTML.
2. Run `python scripts/build-user-guides.py`. It adds the table of contents block (`ert/toc`), the contact form on the support pages (where the source has `<!-- ert:contact-form -->`) and the "Related pages" list, using `../pages.json`.
3. Publish, either way:
   - **Script:** set `ERT_WP_USER` and `ERT_WP_APP_PASSWORD` (an Application Password from Users → Profile), run `python scripts/publish-docs.py` to see which pages differ from the site (`--diff` shows the lines), then `--apply` to update them. WordPress keeps a revision of each update. The script also saves the previous content under `dist/site-backups/`.
   - **By hand:** open the page in the block editor, ⋮ menu → Code editor, replace everything with the file's content, Update.

## Store product page

The same script updates the plugin's page in the store from the files in `../store/`. See `../store/README.md`.

## Notes

- Images of the landing pages are in `images/` and are expected under `/wp-content/uploads/2026/12/`. If they are uploaded in another month, change the addresses in the landing pages.
- After the plugin is approved on WordPress.org, check the wordpress.org address of the "Download" button on the landing pages.
- The contact forms are the theme's custom forms (`form_1796936283` EN, `form_1796933801` TR). The product field is preselected through the shortcode; the option text must match the form's option exactly.
- The table of contents block is provided by the ERT Yazılım theme; it lists H2 and H3 headings (`maxDepth: 2`).
