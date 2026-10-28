/**
 * Easy Essen - US-01: Browse Available Food Items
 */

(() => {
  const section = document.getElementById('food-menu-section');
  const placeholder = document.getElementById('food-menu-placeholder');
  const container = document.getElementById('food-menu-container');

  if (!section || !placeholder || !container) {
    return;
  }

  const createElement = (tagName, className, text) => {
    const element = document.createElement(tagName);
    if (className) {
      element.className = className;
    }
    if (text !== undefined) {
      element.textContent = text;
    }
    return element;
  };

  const renderMenu = ({ categories, items }) => {
    const filterContainer = createElement('div', 'menu-category-filters');
    filterContainer.setAttribute('role', 'group');
    filterContainer.setAttribute('aria-label', 'Filter menu by category');

    const itemContainer = createElement('div', 'menu-items-grid');
    const categoryButtons = [];
    let activeCategoryId = null;

    const updateFilter = (categoryId) => {
      activeCategoryId = categoryId;
      categoryButtons.forEach(({ button, id }) => {
        const isActive = id === activeCategoryId;
        button.classList.toggle('is-active', isActive);
        button.setAttribute('aria-pressed', String(isActive));
      });

      itemContainer.querySelectorAll('.menu-item-card').forEach((card) => {
        const matches = activeCategoryId === null
          || Number(card.dataset.categoryId) === activeCategoryId;
        card.hidden = !matches;
      });
    };

    const addFilterButton = (label, categoryId) => {
      const button = createElement('button', 'menu-category-button', label);
      button.type = 'button';
      button.addEventListener('click', () => updateFilter(categoryId));
      filterContainer.appendChild(button);
      categoryButtons.push({ button, id: categoryId });
    };

    addFilterButton('All items', null);
    categories.forEach((category) => addFilterButton(category.name, category.id));

    items.forEach((item) => {
      const card = createElement('article', 'menu-item-card');
      card.dataset.categoryId = String(item.category_id);

      if (item.image_url) {
        const image = createElement('img', 'menu-item-image');
        image.src = item.image_url;
        image.alt = item.name;
        image.loading = 'lazy';
        card.appendChild(image);
      }

      const content = createElement('div', 'menu-item-content');
      const heading = createElement('h4', 'menu-item-name', item.name);
      const description = createElement(
        'p',
        'menu-item-description',
        item.description || 'No description available.'
      );
      const price = createElement('p', 'menu-item-price', window.EasyEssen
        ? window.EasyEssen.currency.format(item.price)
        : `฿${Number(item.price).toFixed(2)}`);
      const availability = createElement(
        'span',
        item.is_available
          ? 'menu-item-availability is-available'
          : 'menu-item-availability is-sold-out',
        item.is_available ? 'Available' : 'Sold out'
      );
      const action = createElement(
        'button',
        'menu-item-action',
        item.customization_groups.length ? 'Customize' : 'Add to Order'
      );
      action.type = 'button';
      action.disabled = !item.is_available;
      action.addEventListener('click', () => {
        section.dispatchEvent(new CustomEvent('open-customize-modal', {
          bubbles: true,
          detail: {
            foodItem: item,
            customizationGroups: item.customization_groups,
          },
        }));
      });

      content.append(heading, description, price, availability, action);
      card.appendChild(content);
      itemContainer.appendChild(card);
    });

    container.replaceChildren(filterContainer, itemContainer);
    container.hidden = false;
    container.style.display = '';
    placeholder.hidden = true;
    placeholder.style.display = 'none';
    updateFilter(null);
  };

  const showError = (message) => {
    container.replaceChildren(createElement('p', 'menu-load-error', message));
    container.hidden = false;
    container.style.display = '';
    placeholder.hidden = true;
    placeholder.style.display = 'none';
  };

  fetch('api/get_menu.php', {
    headers: { Accept: 'application/json' },
  })
    .then((response) => {
      if (!response.ok) {
        throw new Error(`Menu request failed with status ${response.status}.`);
      }
      return response.json();
    })
    .then((data) => {
      if (!data.success || !Array.isArray(data.categories) || !Array.isArray(data.items)) {
        throw new Error('The menu response has an invalid format.');
      }
      renderMenu(data);
    })
    .catch((error) => {
      console.error('Unable to load food menu:', error);
      showError('The menu could not be loaded. Please refresh the page to try again.');
    });
})();
