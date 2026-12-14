"""
Build ONE self-contained HTML file from this folder (for hosts that accept a single file).

Run:  python3 build.py
Output: dist/rova-foundation.html

It inlines css/styles.css and js/main.js, and turns every images/*.jpg|png
into base64 data that js/main.js drops into the matching <img data-img="...">.
"""
import base64, pathlib, re

root = pathlib.Path(__file__).parent
html = (root / 'index.html').read_text()
css = (root / 'css' / 'styles.css').read_text()
js = (root / 'js' / 'main.js').read_text()

images = {}
def swap_src(match):
    path = root / match.group(1)
    mime = 'image/png' if path.suffix == '.png' else 'image/jpeg'
    images[path.stem] = f'data:{mime};base64,' + base64.b64encode(path.read_bytes()).decode()
    return f'data-img="{path.stem}"'
html = re.sub(r'src="(images/[^"]+)"', swap_src, html)

image_lines = ',\n'.join(f'  "{k}": "{v}"' for k, v in images.items())
html = re.sub(r'<link rel="stylesheet" href="css/styles\.css[^"]*">', lambda m: f'<style>\n{css}</style>', html)
html = html.replace(
    '<script src="js/main.js"></script>',
    f'<script>\n{js}</script>\n'
    '    <!-- IMAGE DATA: every photo and the logo, embedded as base64. Nothing to edit below. -->\n'
    f'    <script>\nwindow.ROVA_IMAGES = {{\n{image_lines}\n}};\n</script>')

out = root / 'dist' / 'rova-foundation.html'
out.write_text(html)
print(f'Wrote {out} ({out.stat().st_size // 1024} KB, {len(images)} images)')
