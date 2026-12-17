"""App icons from the website assistant's logo, on the WPCG navy, for the manifest and the iPhone home screen."""
from pathlib import Path

from PIL import Image

HERE = Path(__file__).resolve().parent
LOGO = HERE / "../../../../capabilities/agentic-web/community-assistant/plugin/fx-agentic-wpcg/assistant/assistant-logo.png"
OUT = HERE / "../web/public"
NAVY = (46, 57, 117, 255)

logo = Image.open(LOGO).convert("RGBA")
for size, name, pad in [(192, "icon-192.png", 0.14), (512, "icon-512.png", 0.14), (512, "icon-maskable-512.png", 0.24), (180, "apple-touch-icon.png", 0.12)]:
    canvas = Image.new("RGBA", (size, size), NAVY)
    inner = int(size * (1 - 2 * pad))
    mark = logo.copy()
    mark.thumbnail((inner, inner), Image.LANCZOS)
    canvas.alpha_composite(mark, ((size - mark.width) // 2, (size - mark.height) // 2))
    canvas.convert("RGB").save(OUT / name, optimize=True)
    print(name, size)
