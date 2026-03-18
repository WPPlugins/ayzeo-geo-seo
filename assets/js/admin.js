/**
 * Ayzeo GEO + SEO Plugin Admin JavaScript
 */

(function($) {
    'use strict';

    // Global Ayzeo object
    window.Ayzeo = {
        init: function() {
            this.bindEvents();
            this.initModals();
            this.initTabs();
        },

        bindEvents: function() {
            // Settings page
            $('#ayzeo-test-token').on('click', this.testToken);
            
            // Dashboard
            $('#ayzeo-analysis-form').on('submit', this.runAnalysis);
            $('#ayzeo-ai-query-form').on('submit', this.runAIQuery);
            $('.view-result').on('click', this.viewResult);
            
            // Content page
            $('#ayzeo-content-form').on('submit', this.generateContent);
            $('.view-content').on('click', this.viewContent);
            $('.copy-content').on('click', this.copyContent);
            $('.create-post').on('click', this.showCreatePostModal);
            $('#create-post-form').on('submit', this.createPost);
            
            // Copy to clipboard
            $('.copy-to-clipboard').on('click', this.copyToClipboard);
            // Bind create-wp-post button in modal
            $(document).on('click', '#create-wp-post', this.showCreatePostModal);
        },

        initModals: function() {
            var self = this;
            
            // Close modal events
            $('.ayzeo-modal-close').on('click', function() {
                $(this).closest('.ayzeo-modal').hide();
            });
            
            // Close modal when clicking outside
            $('.ayzeo-modal').on('click', function(e) {
                if (e.target === this) {
                    $(this).hide();
                }
            });
            
            // ESC key to close modal
            $(document).on('keydown', function(e) {
                if (e.keyCode === 27) {
                    $('.ayzeo-modal').hide();
                }
            });
        },

        initTabs: function() {
            $('.ayzeo-tab-button').on('click', function() {
                var $this = $(this);
                var tab = $this.data('tab');
                var $container = $this.closest('.ayzeo-modal-content');
                
                // Update tab buttons
                $container.find('.ayzeo-tab-button').removeClass('active');
                $this.addClass('active');
                
                // Update tab panels
                $container.find('.tab-panel').removeClass('active');
                $container.find('#tab-' + tab).addClass('active');
            });
        },

        showLoading: function($form) {
            $form.find('button[type="submit"]').prop('disabled', true);
            $form.find('.ayzeo-loading').show();
        },

        hideLoading: function($form) {
            $form.find('button[type="submit"]').prop('disabled', false);
            $form.find('.ayzeo-loading').hide();
        },

        showMessage: function(message, type, $container) {
            var $message = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
            $container.prepend($message);
            
            // Auto-remove after 5 seconds
            setTimeout(function() {
                $message.fadeOut(function() {
                    $(this).remove();
                });
            }, 5000);
        },

        testToken: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $status = $('#ayzeo-token-status');
            var token = $('#ayzeo_api_token').val();
            
            if (!token) {
                $status.removeClass('success').addClass('error').text('Please enter a token').show();
                return;
            }
            
            $button.prop('disabled', true).text('Testing...');
            $status.hide();
            
            $.ajax({
                url: ayzeo_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'ayzeo_test_token',
                    token: token,
                    nonce: ayzeo_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        var message = response.data.message;
                        
                        // If project info is included, add it to the message
                        if (response.data.project) {
                            var project = response.data.project;
                            message += '<br><strong>Project:</strong> ' + project.name + 
                                      '<br><strong>Domain:</strong> ' + project.domain;
                        }
                        
                        $status.removeClass('error').addClass('success').html(message).show();
                    } else {
                        $status.removeClass('success').addClass('error').text(response.data.message).show();
                    }
                },
                error: function() {
                    $status.removeClass('success').addClass('error').text('Connection error. Please try again.').show();
                },
                complete: function() {
                    $button.prop('disabled', false).text('Test Token');
                }
            });
        },

        runAnalysis: function(e) {
            e.preventDefault();
            var $form = $(this);
            var $result = $('#analysis-result');
            // Always use the home URL for analysis
            var url = ayzeo_ajax.home_url || '/';
            Ayzeo.showLoading($form);
            $result.hide();
            $.ajax({
                url: ayzeo_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'ayzeo_run_analysis',
                    url: url,
                    nonce: ayzeo_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        // No summary: just reload to show updated results
                        setTimeout(function() {
                            location.reload();
                        }, 200);
                    } else {
                        $result.html('<div class="analysis-error"><p><strong>Error:</strong> ' + response.data.message + '</p></div>').show();
                    }
                },
                error: function() {
                    $result.html('<div class="analysis-error"><p><strong>Error:</strong> Connection failed. Please try again.</p></div>').show();
                },
                complete: function() {
                    Ayzeo.hideLoading($form);
                }
            });
        },

        runAIQuery: function(e) {
            e.preventDefault();
            
            var $form = $(this);
            var $result = $('#ai-query-result');
            var query = $form.find('input[name="query"]').val();
            
            if (!query) {
                alert('Please enter a search query');
                return;
            }
            
            Ayzeo.showLoading($form);
            $result.hide();
            
            $.ajax({
                url: ayzeo_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'ayzeo_run_ai_query',
                    query: query,
                    nonce: ayzeo_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $form[0].reset();
                        setTimeout(function() {
                            location.reload();
                        }, 200);
                    } else {
                        $result.html('<div class="ai-query-error"><p><strong>Error:</strong> ' + response.data.message + '</p></div>').show();
                    }
                },
                error: function() {
                    $result.html('<div class="ai-query-error"><p><strong>Error:</strong> Connection failed. Please try again.</p></div>').show();
                },
                complete: function() {
                    Ayzeo.hideLoading($form);
                }
            });
        },

        viewResult: function(e) {
            e.preventDefault();
            var $button = $(this);
            var iframeUrl = $button.data('iframe');
            if (!iframeUrl) {
                alert('No results available to view');
                return;
            }
            // Open the iframe URL in a new tab
            window.open(iframeUrl, '_blank');
        },

        generateContent: function(e) {
            e.preventDefault();
            
            var $form = $(this);
            var $result = $('#content-result');
            var query = $form.find('input[name="query"]').val();
            
            if (!query) {
                alert('Please enter a content topic');
                return;
            }
            
            Ayzeo.showLoading($form);
            $result.hide();
            
            $.ajax({
                url: ayzeo_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'ayzeo_generate_content',
                    query: query,
                    nonce: ayzeo_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $form[0].reset();
                        setTimeout(function() {
                            location.reload();
                        }, 300);
                    } else {
                        $result.html('<div class="content-error"><p><strong>Error:</strong> ' + response.data.message + '</p></div>').show();
                    }
                },
                error: function() {
                    $result.html('<div class="content-error"><p><strong>Error:</strong> Connection failed. Please try again.</p></div>').show();
                },
                complete: function() {
                    Ayzeo.hideLoading($form);
                }
            });
        },

        viewContent: function(e) {
            e.preventDefault();
            var $button = $(this);
            var iframeUrl = $button.data('iframe');
            var contentData = $button.data('content');
            if (contentData) {
                try {
                    var data = typeof contentData === 'object' ? contentData : JSON.parse(contentData);
                    $('#content-modal-title').text('Content: ' + (data.query || ''));
                    $('#content-markdown').val(data.contentMarkdown || '');
                    var seoContent = data.seoHtml || '';
                    if (seoContent) {
                        $('#content-seo').html('<div class="ayzeo-rendered-content">' + seoContent + '</div>');
                    } else {
                        $('#content-seo').html('<p class="no-content">No SEO tags available</p>');
                    }
                    var adviceContent = data.adviceMarkdown || '';
                    if (adviceContent) {
                        var adviceHtml = Ayzeo.markdownToHtml(adviceContent);
                        $('#content-advice').html('<div class="ayzeo-rendered-content">' + adviceHtml + '</div>');
                    } else {
                        $('#content-advice').html('<p class="no-content">No advice available</p>');
                    }
                    // Store data for creating post on the button
                    $('#create-wp-post').data('contentData', data);
                    // Remove preview tab and show modal
                    $('#tab-preview').remove();
                    $('.ayzeo-tab-button[data-tab="preview"]').remove();
                    // Add or update the "View Page on Ayzeo" button in the modal footer
                    var $footer = $('#ayzeo-content-modal .ayzeo-modal-footer');
                    $footer.find('.view-on-ayzeo').remove();
                    if (iframeUrl || data.iframeUrl) {
                        var url = iframeUrl || data.iframeUrl;
                        var $btn = $('<button class="button button-secondary view-on-ayzeo" style="margin-right:10px;">View Page on Ayzeo</button>');
                        $btn.on('click', function(ev) { ev.preventDefault(); window.open(url, '_blank'); });
                        $footer.prepend($btn);
                    }
                    // Preselect the advice tab
                    var $modal = $('#ayzeo-content-modal .ayzeo-modal-content');
                    $modal.find('.ayzeo-tab-button').removeClass('active');
                    $modal.find('.ayzeo-tab-button[data-tab="advice"]').addClass('active');
                    $modal.find('.tab-panel').removeClass('active');
                    $modal.find('#tab-advice').addClass('active');
                    $('#ayzeo-content-modal').show();
                } catch (e) {
                    console.error('Error parsing content data:', e);
                    alert('Error loading content data: ' + e.message);
                }
            } else if (iframeUrl) {
                var $footer = $('#ayzeo-content-modal .ayzeo-modal-footer');
                $footer.find('.view-on-ayzeo').remove();
                var $btn = $('<button class="button button-secondary view-on-ayzeo" style="margin-right:10px;">View Page on Ayzeo</button>');
                $btn.on('click', function(ev) { ev.preventDefault(); window.open(iframeUrl, '_blank'); });
                $footer.prepend($btn);
                // Preselect the advice tab
                var $modal = $('#ayzeo-content-modal .ayzeo-modal-content');
                $modal.find('.ayzeo-tab-button').removeClass('active');
                $modal.find('.ayzeo-tab-button[data-tab="advice"]').addClass('active');
                $modal.find('.tab-panel').removeClass('active');
                $modal.find('#tab-advice').addClass('active');
                $('#ayzeo-content-modal').show();
            } else {
                alert('No content available to view');
            }
        },

        copyContent: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var markdown = $button.data('markdown');
            
            console.log('Copy content:', {markdown: markdown});
            
            if (!markdown) {
                alert('No content to copy');
                return;
            }
            
            // Handle both encoded and non-encoded data
            try {
                if (typeof markdown === 'string' && markdown.indexOf('%') !== -1) {
                    markdown = decodeURIComponent(markdown);
                }
            } catch (e) {
                console.log('No need to decode:', markdown);
            }
            
            Ayzeo.copyTextToClipboard(markdown, $button);
        },

        showCreatePostModal: function(e) {
            e.preventDefault();
            var $button = $(this);
            // Try to get full content data from the button (for modal popup case)
            var contentData = $button.data('contentData');
            var contentId, query, content;
            if (contentData) {
                // If present, use the full object
                contentId = contentData.id;
                query = contentData.query;
                content = contentData.contentMarkdown;
            } else {
                // Fallback to legacy attributes (listing button)
                contentId = $button.data('id');
                query = $button.data('query');
                content = $button.data('content');
            }
            // Populate form
            $('#post-title').val(query);
            $('#content-id').val(contentId);
            $('#content-data').val(content);
            // Render live preview
            var html = Ayzeo.markdownToHtml(content);
            $('#ayzeo-post-preview').html(html);
            // Set the HTML to a hidden field for backend
            if ($('#content-html').length === 0) {
                $('<input type="hidden" id="content-html" name="content_html" />').appendTo('#create-post-form');
            }
            $('#content-html').val(html);
            // Update summary
            Ayzeo.updatePostSummary();
            // Bind change events for summary
            $('#create-post-form input, #create-post-form select').off('change.ayzeo').on('change.ayzeo', Ayzeo.updatePostSummary);
            // Show modal
            $('#ayzeo-post-modal').show();
        },

        updatePostSummary: function() {
            var type = $('#post-type').val();
            var status = $('#post-status').val();
            var seo = $('#include-seo').is(':checked');
            var summary = '';
            summary += type === 'page' ? 'A new <strong>Page</strong>' : 'A new <strong>Post</strong>';
            summary += ' will be created as <strong>' + (status === 'publish' ? 'Published' : 'Draft') + '</strong>.';
            summary += seo ? ' <strong>SEO meta tags</strong> will be included.' : ' <strong>SEO meta tags</strong> will <u>not</u> be included.';
            $('#ayzeo-post-summary').html(summary);
        },

        createPost: function(e) {
            e.preventDefault();
            var $form = $(this);
            // Always update content_html before submit
            var content = $('#content-data').val();
            var html = Ayzeo.markdownToHtml(content);
            $('#content-html').val(html);
            var formData = $form.serialize();
            // Add nonce
            formData += '&nonce=' + ayzeo_ajax.nonce;
            var $submitButton = $form.find('button[type="submit"]');
            $submitButton.prop('disabled', true).text('Creating...');
            $.ajax({
                url: ayzeo_ajax.ajax_url,
                type: 'POST',
                data: formData + '&action=ayzeo_create_post',
                success: function(response) {
                    if (response.success) {
                        $('#ayzeo-post-modal').hide();
                        // Redirect directly to the edit page
                        if (response.data.edit_url) {
                            window.location.href = response.data.edit_url;
                        }
                    } else {
                        alert('Error creating post: ' + response.data.message);
                    }
                },
                error: function() {
                    alert('Connection error. Please try again.');
                },
                complete: function() {
                    $submitButton.prop('disabled', false).text('Create Post');
                }
            });
        },

        copyToClipboard: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var target = $button.data('target');
            var $target = $('#' + target);
            var text = '';
            
            console.log('Copy to clipboard:', {target: target, element: $target});
            
            if ($target.length > 0) {
                if ($target.is('textarea') || $target.is('input')) {
                    text = $target.val();
                } else {
                    // For rendered content, get the original data instead of rendered HTML
                    var $renderedContent = $target.find('.ayzeo-rendered-content');
                    if ($renderedContent.length > 0) {
                        // This is rendered content, get the original source
                        if (target === 'content-seo') {
                            // Get original SEO HTML
                            var contentData = $('#create-wp-post').data('contentData');
                            text = contentData && contentData.seoHtml ? contentData.seoHtml : $renderedContent.html();
                        } else if (target === 'content-advice') {
                            // Get original advice markdown
                            var contentData = $('#create-wp-post').data('contentData');
                            text = contentData && contentData.adviceMarkdown ? contentData.adviceMarkdown : $renderedContent.text();
                        } else {
                            text = $target.text();
                        }
                    } else {
                        text = $target.text() || $target.html();
                    }
                }
            }
            
            console.log('Text to copy:', text);
            
            if (!text) {
                alert('No content to copy');
                return;
            }
            
            Ayzeo.copyTextToClipboard(text, $button);
        },

        copyTextToClipboard: function(text, $button) {
            if (navigator.clipboard && window.isSecureContext) {
                // Use modern clipboard API
                navigator.clipboard.writeText(text).then(function() {
                    Ayzeo.showCopySuccess($button);
                }).catch(function() {
                    Ayzeo.fallbackCopyTextToClipboard(text, $button);
                });
            } else {
                // Fallback for older browsers
                Ayzeo.fallbackCopyTextToClipboard(text, $button);
            }
        },

        fallbackCopyTextToClipboard: function(text, $button) {
            var textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.left = '-999999px';
            textArea.style.top = '-999999px';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            
            try {
                var successful = document.execCommand('copy');
                if (successful) {
                    Ayzeo.showCopySuccess($button);
                } else {
                    alert('Copy failed. Please copy manually.');
                }
            } catch (err) {
                alert('Copy not supported. Please copy manually.');
            }
            
            document.body.removeChild(textArea);
        },

        showCopySuccess: function($button) {
            $button.addClass('copied');
            setTimeout(function() {
                $button.removeClass('copied');
            }, 2000);
        },

        markdownToHtml: function(markdown) {
            if (!markdown) return '';
            
            if (window.marked && typeof window.marked.parse === 'function') {
                return window.marked.parse(markdown);
            }
            // fallback: legacy parser
            var html = markdown;
            // Headers
            html = html.replace(/^### (.+)$/gm, '<h3>$1</h3>');
            html = html.replace(/^## (.+)$/gm, '<h2>$1</h2>');
            html = html.replace(/^# (.+)$/gm, '<h1>$1</h1>');
            // Bold and italic
            html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            html = html.replace(/\*(.+?)\*/g, '<em>$1</em>');
            // Links
            html = html.replace(/\[(.+?)\]\((.+?)\)/g, '<a href="$2" target="_blank">$1</a>');
            // Lists
            html = html.replace(/^\- (.+)$/gm, '<li>$1</li>');
            html = html.replace(/(<li>.*<\/li>)/gs, '<ul>$1</ul>');
            // Line breaks and paragraphs
            html = html.replace(/\n\n/g, '</p><p>');
            html = html.replace(/\n/g, '<br>');
            // Wrap in paragraphs if not already wrapped
            if (!html.includes('<p>') && !html.includes('<h1>') && !html.includes('<h2>') && !html.includes('<h3>') && !html.includes('<ul>')) {
                html = '<p>' + html + '</p>';
            }
            // Clean up
            html = html.replace(/<p><\/p>/g, '');
            html = html.replace(/<p><h/g, '<h');
            html = html.replace(/<\/h([1-6])><\/p>/g, '</h$1>');
            html = html.replace(/<p><ul>/g, '<ul>');
            html = html.replace(/<\/ul><\/p>/g, '</ul>');
            return html;
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        Ayzeo.init();
    });

})(jQuery); 