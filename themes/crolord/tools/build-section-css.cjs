#!/usr/bin/env node
'use strict';

// The empty-content About / Markets / Wayfarer / Boughs / Keepsakes templates
// share the site shell, but do not render the home journal, editorial reader,
// search/discovery, category archive, sidebar, or retired About layouts.
// This is a denylist of those known layouts, not a static-DOM purge: state
// classes, plugin markup, comments, menu/dialog controls and unknown selectors
// are retained. PHP must select core.min.css when page content can be rendered.
// Install the adjacent validation package or provide these packages on NODE_PATH.
const fs = require('node:fs');
const path = require('node:path');
function dependency(name) {
  return require(require.resolve(name, { paths: [__dirname, path.resolve(__dirname, '../../../validation')] }));
}
const postcss = dependency('postcss');
const selectorParser = dependency('postcss-selector-parser');

const excludedLayout = /^(?:home-(?!colophon$)|reading-|post-(?!password-required$)|topic-|discovery-|sidebar(?:$|-)|category-|about-|archive-|popular-|widget(?:$|_)|entry-(?!content$)|chatgpt-|conversation-)/;

function isUnusedLayout(selector) {
  let unused = false;
  selector.walkClasses(node => {
    // A class nested in :not(), :has(), :is() or :where() is not necessarily
    // required for the selector to match. Keep that complete expression.
    let parent = node.parent;
    while (parent && parent !== selector) {
      if (parent.type === 'pseudo') return;
      parent = parent.parent;
    }
    if (excludedLayout.test(node.value)) unused = true;
  });
  return unused;
}

function buildSectionCss(input) {
  const root = postcss.parse(input);
  const removed = [];
  root.walkRules(rule => {
    if (rule.parent.type === 'atrule' && /keyframes$/i.test(rule.parent.name)) return;
    const selectors = selectorParser().astSync(rule.selector);
    selectors.each(selector => {
      if (!isUnusedLayout(selector)) return;
      removed.push(selector.toString());
      selector.remove();
    });
    if (!selectors.nodes.length) rule.remove();
    else rule.selector = selectors.toString();
  });
  // Remove empty containers from the inside out; never reorder or merge rules.
  let changed;
  do {
    changed = false;
    root.walkAtRules(rule => {
      if (rule.nodes && !rule.nodes.length) { rule.remove(); changed = true; }
    });
  } while (changed);
  return { css: root.toString(), removed };
}

if (require.main === module) {
  const directory = path.resolve(__dirname, '../assets/css');
  const input = fs.readFileSync(path.join(directory, 'core.min.css'), 'utf8');
  const result = buildSectionCss(input);
  fs.writeFileSync(path.join(directory, 'section.min.css'), result.css);
  console.log(`Section CSS: ${Buffer.byteLength(input)} -> ${Buffer.byteLength(result.css)} bytes; ${result.removed.length} unused layout selectors removed.`);
}

module.exports = { buildSectionCss };
