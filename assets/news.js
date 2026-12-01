(() => {
  'use strict';

  const selectors = {
    article: '[data-news-article]',
    articleCrumb: '[data-news-article-crumb]',
    currentCrumb: '[data-news-current]',
    featured: '[data-news-featured]',
    grid: '[data-news-grid]',
    intro: '.news-intro',
    list: '[data-news-list]',
    parentCrumb: '[data-news-parent]',
    recent: '[data-news-recent]',
    status: '[data-news-status]',
  };
  const page = Object.fromEntries(Object.entries(selectors).map(([key, selector]) => [key, document.querySelector(selector)]));
  const dateFormat = new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Europe/Moscow',
  });
  const idPattern = /^[a-f0-9]{24}$/;
  const datePattern = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/;

  function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  }

  function nonemptyText(value) {
    return typeof value === 'string' && value.trim() ? value.trim() : '';
  }

  function articlePath(id) {
    return './?id=' + encodeURIComponent(id);
  }

  function link(href, text, className) {
    const anchor = element('a', className, text);
    anchor.href = href;
    return anchor;
  }

  function validDate(value) {
    return typeof value === 'string' && datePattern.test(value) && Number.isFinite(Date.parse(value));
  }

  function httpsAddress(value) {
    if (typeof value !== 'string') return null;
    try {
      const url = new URL(value);
      return url.protocol === 'https:' && !url.username && !url.password ? url.href : null;
    } catch {
      return null;
    }
  }

  function normalise(item) {
    if (!item || typeof item.id !== 'string' || !idPattern.test(item.id) || !validDate(item.publishedAt)) return null;
    const title = nonemptyText(item.title);
    const summary = nonemptyText(item.summary);
    const category = nonemptyText(item.category);
    const sourceName = nonemptyText(item.source?.name);
    const sourceUrl = httpsAddress(item.source?.url);
    if (!title || !summary || !category || !Array.isArray(item.paragraphs)) return null;

    const imageKind = item.imageKind === 'template' ? 'template' : 'ai';
    const paragraphs = item.paragraphs.map(nonemptyText);
    if ((!paragraphs.length && imageKind !== 'template') || paragraphs.some(paragraph => !paragraph)) return null;

    const imageStem = 'media/' + item.id;
    const image = item.image === imageStem + '.png' || item.image === imageStem + '.webp' ? item.image : null;

    return {
      id: item.id,
      title,
      summary,
      category,
      paragraphs,
      publishedAt: item.publishedAt,
      source: sourceName && sourceUrl ? {
        name: sourceName,
        url: sourceUrl,
        publishedAt: validDate(item.source.publishedAt) ? item.source.publishedAt : null,
      } : null,
      image,
      imageKind,
    };
  }

  function time(value) {
    const node = element('time', null, dateFormat.format(new Date(value)));
    node.dateTime = value;
    return node;
  }

  function metadata(item) {
    const node = element('div', 'news-meta');
    node.append(element('span', 'news-category', item.category), time(item.publishedAt));
    return node;
  }

  function sourceLink(source, showDate = false) {
    const container = element('span', 'news-source');
    const anchor = link(source.url, source.name);
    anchor.rel = 'noopener noreferrer';
    if (showDate) container.append('Источник — ');
    container.append(anchor);
    if (showDate && source.publishedAt) container.append(' · ', time(source.publishedAt));
    return container;
  }

  function cover(item, className, lazy) {
    const image = element('img', className);
    image.addEventListener('error', () => image.remove(), { once: true });
    image.alt = '';
    image.width = 1536;
    image.height = 1024;
    image.loading = lazy ? 'lazy' : 'eager';
    image.decoding = 'async';
    image.src = './' + item.image;
    return image;
  }

  function status(message, action) {
    page.status.replaceChildren(element('p', null, message));
    if (action) page.status.append(action);
    page.status.hidden = false;
  }

  function renderFeatured(item) {
    const body = element('div', 'news-featured-body');
    const heading = element('h2', null, item.title);
    heading.id = 'news-featured-title';
    body.append(metadata(item), heading, element('p', 'news-summary', item.summary),
      link(articlePath(item.id), 'Читать новость', 'btn alt'));
    page.featured.append(body);
    if (item.image) page.featured.append(cover(item, 'news-featured-image', false));
  }

  function renderCard(item) {
    const card = element('article', 'news-card');
    const body = element('div', 'news-card-body');
    const heading = element('h3');
    heading.append(link(articlePath(item.id), item.title, 'news-card-title'));
    body.append(metadata(item), heading, element('p', 'news-summary', item.summary));
    if (item.source) body.append(sourceLink(item.source));
    if (item.image) card.append(cover(item, 'news-card-image', true));
    card.append(body);
    return card;
  }

  function renderList(items) {
    renderFeatured(items[0]);
    if (items.length > 1) {
      page.grid.append(...items.slice(1).map(renderCard));
      page.recent.hidden = false;
    }
    page.status.hidden = true;
    page.list.hidden = false;
  }

  function renderArticle(item) {
    const title = element('h1', null, item.title);
    const summary = element('p', 'news-article-summary', item.summary);
    const body = element('div', 'news-article-body');
    const source = element('div', 'news-article-source');
    if (item.source) source.append(sourceLink(item.source, true));
    if (item.image && item.imageKind !== 'template') {
      source.append(element('span', 'note', 'Иллюстрация сгенерирована ИИ'));
    }
    body.append(...item.paragraphs.map(paragraph => element('p', null, paragraph)));
    if (source.childNodes.length) body.append(source);
    body.append(link('./', 'Все новости', 'news-back'));

    page.article.append(metadata(item), title, summary);
    if (item.image) page.article.append(cover(item, 'news-article-cover', false));
    page.article.append(body);
    page.currentCrumb.hidden = true;
    page.parentCrumb.hidden = false;
    page.articleCrumb.hidden = false;
    page.intro.hidden = true;
    page.status.hidden = true;
    page.article.hidden = false;

    document.title = item.title + ' — Разработка - ИИ';
    document.querySelector('meta[name="description"]')?.setAttribute('content', item.summary);
    const canonical = document.querySelector('link[rel="canonical"]');
    if (canonical) canonical.href = new URL(articlePath(item.id), canonical.href).href;
  }

  async function load() {
    status('Загружаем новости…');
    try {
      const response = await fetch('./feed.json', { cache: 'no-cache' });
      const feed = response.status === 404 ? { version: 1, items: [] } : await readFeed(response);
      const items = [...new Map(feed.items.map(normalise).filter(Boolean).map(item => [item.id, item])).values()]
        .sort((first, second) => Date.parse(second.publishedAt) - Date.parse(first.publishedAt));
      if (feed.items.length && !items.length) throw new Error('Invalid news items');

      const requestedId = new URLSearchParams(window.location.search).get('id');
      if (requestedId !== null) {
        const item = items.find(entry => entry.id === requestedId);
        if (item) renderArticle(item);
        else status('Новость не найдена.', link('./', 'Все новости'));
      } else if (items.length) {
        renderList(items);
      } else {
        status('Опубликованных новостей пока нет.', link('../blog.html', 'Читать блог'));
      }
    } catch {
      status('Новости временно недоступны. Попробуйте обновить страницу.', link('../blog.html', 'Читать блог'));
    }
  }

  async function readFeed(response) {
    if (!response.ok) throw new Error('News feed unavailable');
    const feed = await response.json();
    if (!feed || feed.version !== 1 || !Array.isArray(feed.items)) throw new Error('Invalid news feed');
    return feed;
  }

  void load();
})();
