/**
 * Alpha Insights - Submenu Scroll Functionality
 * Handles horizontal scrolling for submenu with scroll buttons and custom scrollbar
 * 
 * @package Alpha Insights
 * @version 1.0.0
 */

(function($) {
    'use strict';

    // Wait for DOM to be ready
    $(document).ready(function() {
        initHorizontalScrollMenu();
        initSubmenuActiveState();
        initSubmenuFlyouts();
    });

    /**
     * Report categories open a list of their reports on hover or keyboard focus, so you can jump straight to a
     * report in another category. The lists sit outside the sideways-scrolling bar (which would clip them) and
     * are placed under their category here. Touch screens and narrow windows keep plain links.
     */
    function initSubmenuFlyouts() {
        const wrapper = document.querySelector('.wpd-nav-wrapper');
        const bar = document.querySelector('.wpd-sub-menu');
        const triggers = document.querySelectorAll('.wpd-sub-menu-li[data-flyout]');
        if (!wrapper || !bar || !triggers.length) {
            return;
        }

        const canHover = window.matchMedia('(hover: hover) and (pointer: fine)');
        let openItem = null;
        let closeTimer = null;

        function flyoutOf(item) {
            return document.getElementById(item.dataset.flyout);
        }

        function cancelClose() {
            if (closeTimer) {
                clearTimeout(closeTimer);
                closeTimer = null;
            }
        }

        function close() {
            cancelClose();
            if (!openItem) {
                return;
            }
            const flyout = flyoutOf(openItem);
            if (flyout) {
                flyout.classList.remove('is-open');
            }
            const link = openItem.querySelector('a');
            if (link) {
                link.setAttribute('aria-expanded', 'false');
            }
            openItem.classList.remove('is-flyout-open');
            openItem = null;
        }

        function closeSoon() {
            cancelClose();
            closeTimer = setTimeout(close, 180);
        }

        function open(item) {
            cancelClose();
            if (openItem === item) {
                return;
            }
            close();
            const flyout = flyoutOf(item);
            if (!flyout) {
                return;
            }
            const itemRect = item.getBoundingClientRect();
            const wrapperRect = wrapper.getBoundingClientRect();
            flyout.classList.add('is-open');
            // Under the category, kept inside the menu area.
            const maxLeft = Math.max(0, wrapperRect.width - flyout.offsetWidth - 8);
            flyout.style.left = Math.min(Math.max(0, itemRect.left - wrapperRect.left), maxLeft) + 'px';
            flyout.style.top = (itemRect.bottom - wrapperRect.top + 2) + 'px';
            const link = item.querySelector('a');
            if (link) {
                link.setAttribute('aria-expanded', 'true');
            }
            item.classList.add('is-flyout-open');
            openItem = item;
        }

        // Pressing the mouse on the bar may start a drag-scroll: no list while that happens.
        let pointerDown = false;
        bar.addEventListener('mousedown', function() { pointerDown = true; close(); });
        document.addEventListener('mouseup', function() { pointerDown = false; });

        triggers.forEach(function(item) {
            const flyout = flyoutOf(item);
            if (!flyout) {
                return;
            }
            item.addEventListener('mouseenter', function() {
                if (canHover.matches && !pointerDown) {
                    open(item);
                }
            });
            item.addEventListener('mouseleave', closeSoon);
            flyout.addEventListener('mouseenter', cancelClose);
            flyout.addEventListener('mouseleave', closeSoon);

            const link = item.querySelector('a');
            if (link) {
                // Keyboard: arrow down opens the list and moves into it.
                link.addEventListener('keydown', function(e) {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        open(item);
                        const first = flyout.querySelector('a');
                        if (first) {
                            first.focus();
                        }
                    }
                });
            }
            flyout.addEventListener('keydown', function(e) {
                const links = Array.prototype.slice.call(flyout.querySelectorAll('a'));
                const index = links.indexOf(document.activeElement);
                if (e.key === 'ArrowDown' && index < links.length - 1) {
                    e.preventDefault();
                    links[index + 1].focus();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (index > 0) {
                        links[index - 1].focus();
                    } else if (link) {
                        link.focus();
                    }
                }
            });
            // Leaving the list with Tab closes it.
            flyout.addEventListener('focusout', function(e) {
                if (!flyout.contains(e.relatedTarget) && !item.contains(e.relatedTarget)) {
                    close();
                }
            });
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && openItem) {
                const link = openItem.querySelector('a');
                close();
                if (link) {
                    link.focus();
                }
            }
        });
        bar.addEventListener('scroll', close, { passive: true });
        window.addEventListener('resize', close);
    }

    /**
     * Keep the horizontal submenu highlight in sync with the current admin URL.
     * Supports client-side navigation used by the expense manager React app.
     */
    function initSubmenuActiveState() {
        syncSubmenuActiveState();

        window.addEventListener('popstate', syncSubmenuActiveState);
        window.addEventListener('wpd:subpage-change', syncSubmenuActiveState);
    }

    function syncSubmenuActiveState() {
        const params = new URLSearchParams(window.location.search);
        const currentPage = params.get('page') || '';
        let currentSubpage = params.get('subpage');
        const items = document.querySelectorAll('.wpd-sub-menu-item');

        if (!items.length) {
            return;
        }

        // Report pages: the server highlights the report group, and the URL
        // names a report rather than the group, so keep the server's choice.
        if (document.querySelector('.wpd-tertiary-menu')) {
            return;
        }

        // Legacy experiments editor URL used wpd-action=edit instead of subpage=edit.
        if (!currentSubpage && params.get('wpd-action') === 'edit') {
            currentSubpage = 'edit';
        }

        if (!currentSubpage && currentPage) {
            const emptySubpageSamePage = Array.from(items).find(function(item) {
                return item.dataset.page === currentPage && !item.dataset.subpage;
            });

            if (emptySubpageSamePage) {
                currentSubpage = '';
            } else {
                const firstSamePageItem = Array.from(items).find(function(item) {
                    return item.dataset.page === currentPage;
                });

                if (firstSamePageItem) {
                    currentSubpage = firstSamePageItem.dataset.subpage || '';
                }
            }
        }

        const matches = Array.from(items).filter(function(item) {
            return (item.dataset.page || '') === currentPage && (item.dataset.subpage || '') === (currentSubpage || '');
        });

        // No item matches this URL (e.g. a page reached through an alias): keep the server's highlight.
        if (!matches.length) {
            return;
        }

        items.forEach(function(item) {
            item.classList.toggle('nav-tab-active', matches.indexOf(item) !== -1);
        });
    }

    window.wpdSyncSubmenuActiveState = syncSubmenuActiveState;

    /**
     * Horizontal Scrolling Menu with Drag, Scroll Controls, and Gradient Fades
     * Responsive - only activates when menu needs scrolling
     */
    function initHorizontalScrollMenu() {
        const container = document.querySelector('.wpd-sub-menu-container');
        if (!container) return;

        const menu = container.querySelector('.wpd-sub-menu');
        const fadeLeft = container.querySelector('.wpd-sub-menu-fade-left');
        const fadeRight = container.querySelector('.wpd-sub-menu-fade-right');
        const btnLeft = container.querySelector('.wpd-sub-menu-scroll-left');
        const btnRight = container.querySelector('.wpd-sub-menu-scroll-right');
        const scrollbarThumb = container.querySelector('.wpd-sub-menu-scrollbar-thumb');

        if (!menu || !fadeLeft || !fadeRight || !btnLeft || !btnRight || !scrollbarThumb) return;

        let isDown = false;
        let startX;
        let scrollLeft;

        // Check if menu needs scrolling
        function updateScrollState() {
            const isScrollable = menu.scrollWidth > menu.clientWidth;
            
            if (isScrollable) {
                container.classList.add('has-scroll');
                updateFadeVisibility();
            } else {
                container.classList.remove('has-scroll');
                container.classList.remove('at-start', 'at-end');
                fadeLeft.classList.remove('show');
                fadeRight.classList.remove('show');
            }
        }

        // Update custom scrollbar position
        function updateCustomScrollbar() {
            const scrollPosition = menu.scrollLeft;
            const maxScroll = menu.scrollWidth - menu.clientWidth;
            const scrollPercentage = maxScroll > 0 ? scrollPosition / maxScroll : 0;
            
            // Calculate thumb width and position
            const thumbWidth = (menu.clientWidth / menu.scrollWidth) * 100;
            const thumbPosition = scrollPercentage * (100 - thumbWidth);
            
            scrollbarThumb.style.width = thumbWidth + '%';
            scrollbarThumb.style.left = thumbPosition + '%';
        }

        // Update fade visibility based on scroll position
        function updateFadeVisibility() {
            const scrollPosition = menu.scrollLeft;
            const maxScroll = menu.scrollWidth - menu.clientWidth;
            const threshold = 5; // Small threshold for edge detection

            // Update start/end classes for button states
            if (scrollPosition <= threshold) {
                container.classList.add('at-start');
                fadeLeft.classList.remove('show');
            } else {
                container.classList.remove('at-start');
                fadeLeft.classList.add('show');
            }

            if (scrollPosition >= maxScroll - threshold) {
                container.classList.add('at-end');
                fadeRight.classList.remove('show');
            } else {
                container.classList.remove('at-end');
                fadeRight.classList.add('show');
            }
            
            // Update custom scrollbar
            updateCustomScrollbar();
        }

        // Scroll by a specific amount
        function scrollBy(amount) {
            menu.scrollBy({
                left: amount,
                behavior: 'smooth'
            });
        }

        // Button click handlers
        btnLeft.addEventListener('click', function(e) {
            e.preventDefault();
            scrollBy(-200); // Scroll left by 200px
        });

        btnRight.addEventListener('click', function(e) {
            e.preventDefault();
            scrollBy(200); // Scroll right by 200px
        });

        // Dragging functionality - works on entire menu including links
        let dragStartX = 0;
        let dragDistance = 0;
        let lastScrollLeft = 0;
        const dragThreshold = 5; // Minimum pixels to consider it a drag

        // Prevent default drag behavior on all links
        menu.addEventListener('dragstart', function(e) {
            e.preventDefault();
            return false;
        });

        // Mouse events
        menu.addEventListener('mousedown', function(e) {
            isDown = true;
            dragStartX = e.pageX;
            dragDistance = 0;
            startX = e.pageX;
            scrollLeft = menu.scrollLeft;
            lastScrollLeft = menu.scrollLeft;
            menu.style.scrollBehavior = 'auto'; // Disable smooth scrolling while dragging
            
            // Prevent default to stop any drag ghost images
            if (e.target.tagName === 'A') {
                e.preventDefault();
            }
        });

        document.addEventListener('mouseleave', function() {
            isDown = false;
            menu.classList.remove('dragging');
            menu.style.scrollBehavior = 'smooth';
        });

        document.addEventListener('mouseup', function() {
            isDown = false;
            menu.classList.remove('dragging');
            menu.style.scrollBehavior = 'smooth';
        });

        document.addEventListener('mousemove', function(e) {
            if (!isDown) return;
            
            e.preventDefault();
            const deltaX = e.pageX - startX;
            dragDistance = Math.abs(e.pageX - dragStartX);
            
            // Only start dragging if moved more than threshold
            if (dragDistance > dragThreshold) {
                menu.classList.add('dragging');
                menu.scrollLeft = scrollLeft - deltaX;
            }
        });

        // Touch events for mobile
        let touchStartX = 0;
        let touchStartScrollLeft = 0;
        let touchDistance = 0;
        
        menu.addEventListener('touchstart', function(e) {
            touchStartX = e.touches[0].pageX;
            touchDistance = 0;
            touchStartScrollLeft = menu.scrollLeft;
        }, { passive: true });

        menu.addEventListener('touchmove', function(e) {
            const touchX = e.touches[0].pageX;
            const deltaX = touchX - touchStartX;
            touchDistance = Math.abs(deltaX);
            
            if (touchDistance > dragThreshold) {
                // Direct scroll without multiplier for more natural touch feel
                menu.scrollLeft = touchStartScrollLeft - deltaX;
            }
        }, { passive: true });

        // Prevent link navigation when dragging
        menu.addEventListener('click', function(e) {
            if (dragDistance > dragThreshold || touchDistance > dragThreshold) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            }
        }, true);

        // Listen to scroll events to update fades
        menu.addEventListener('scroll', updateFadeVisibility);

        // Make custom scrollbar draggable
        let isScrollbarDragging = false;
        let scrollbarStartX = 0;
        let scrollbarStartScroll = 0;

        scrollbarThumb.addEventListener('mousedown', function(e) {
            e.preventDefault();
            isScrollbarDragging = true;
            scrollbarStartX = e.clientX;
            scrollbarStartScroll = menu.scrollLeft;
            document.body.style.userSelect = 'none';
        });

        document.addEventListener('mousemove', function(e) {
            if (!isScrollbarDragging) return;
            
            const deltaX = e.clientX - scrollbarStartX;
            const scrollbarWidth = scrollbarThumb.parentElement.offsetWidth;
            const scrollRatio = menu.scrollWidth / scrollbarWidth;
            
            menu.scrollLeft = scrollbarStartScroll + (deltaX * scrollRatio);
        });

        document.addEventListener('mouseup', function() {
            if (isScrollbarDragging) {
                isScrollbarDragging = false;
                document.body.style.userSelect = '';
            }
        });

        // Initial state check
        updateScrollState();

        // Re-check on window resize
        let resizeTimeout;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(updateScrollState, 150);
        });
    }

})(jQuery);











