# Sphinx configuration of the documentation, published on Read the Docs.
# The pages are Markdown files (MyST). Build locally with:
#   docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/app -w /app python:3.13-slim sh -c \
#     'pip install -q --user -r docs/requirements.txt && python -m sphinx -W --keep-going docs docs/_build/html'

project = 'Turnout'
author = 'Tibor Kotosz'
copyright = 'Tibor Kotosz'

extensions = ['myst_parser']
source_suffix = {'.md': 'markdown'}
exclude_patterns = ['_build']

# headings get anchors, so pages can link to sections: [text](routes.md#patterns)
myst_heading_anchors = 3

html_theme = 'shibuya'
html_title = 'Turnout'

# PHP blocks that are fragments (no `<?php` at the top) are highlighted too: Pygments' PHP lexer
# reads code only after `<?php` unless told to start inline, and whole files keep their tag.
from pygments.lexers import PhpLexer


class PhpFragmentLexer(PhpLexer):
    def get_tokens_unprocessed(self, text):
        self.startinline = not text.lstrip().startswith('<?')
        return super().get_tokens_unprocessed(text)


def setup(app):
    app.add_lexer('php', PhpFragmentLexer)
