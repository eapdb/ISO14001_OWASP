import yaml
import sys
from pathlib import Path
files = [Path('.github/workflows/generate-composer-lock.yml'), Path('.github/workflows/composer-audit.yml'), Path('.github/dependabot.yml')]
for f in files:
    try:
        text = f.read_text(encoding='utf-8')
        yaml.safe_load(text)
        print(f'{f}: OK')
    except Exception as e:
        print(f'{f}: ERROR: {e}')
sys.exit(0)
