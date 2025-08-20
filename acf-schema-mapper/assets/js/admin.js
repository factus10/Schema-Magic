/**
 * ACF Schema Mapper Admin JavaScript
 */

(function($) {
    'use strict';
    
    var AcfSchemaMapper = {
        
        init: function() {
            this.bindEvents();
            this.initBrowser();
        },
        
        bindEvents: function() {
            // Main page events
            $(document).on('click', '.asf-create-mapping', this.openMappingModal);
            $(document).on('click', '.asf-edit-mapping', this.openMappingModal);
            $(document).on('click', '.asf-test-schema', this.testSchema);
            $(document).on('click', '.asf-update-schema-definitions', this.updateDefinitions);
            
            // Modal events
            $(document).on('click', '.asf-modal-close', this.closeModal);
            $(document).on('click', '.asf-modal', function(e) {
                if (e.target === this) {
                    AcfSchemaMapper.closeModal();
                }
            });
            
            // Schema browser events
            $(document).on('click', '.asf-category-toggle', this.toggleCategory);
            $(document).on('click', '.asf-type-link', this.showTypeDetails);
            $(document).on('input', '#asf-schema-search', this.searchSchemaTypes);
            
            // Suggestion events
            $(document).on('click', '.asf-suggestion', this.selectSuggestion);
        },
        
        openMappingModal: function(e) {
            e.preventDefault();
            
            var $btn = $(this);
            var postType = $btn.data('post-type');
            var isEdit = $btn.hasClass('asf-edit-mapping');
            
            $('#asf-modal-title').text(
                isEdit ? 
                acfSchemaMapper.strings.editMapping : 
                acfSchemaMapper.strings.createMapping
            );
            
            $('#asf-mapping-content').html('<div class="asf-loading">' + acfSchemaMapper.strings.loading + '</div>');
            $('#asf-mapping-modal').show();
            
            // Load mapping interface
            AcfSchemaMapper.loadMappingInterface(postType, isEdit);
        },
        
        loadMappingInterface: function(postType, isEdit) {
            var data = {
                action: 'acf_schema_mapper_get_cpt_suggestions',
                post_type: postType,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.renderMappingInterface(postType, response.data, isEdit);
                    } else {
                        AcfSchemaMapper.showError(response.data.message);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                });
        },
        
        renderMappingInterface: function(postType, suggestions, isEdit) {
            var html = '<div class="asf-mapping-interface">';
            
            // Step 1: Schema Type Selection
            html += '<div class="asf-step asf-step-1">';
            html += '<h3><span class="asf-step-number">1</span> ' + acfSchemaMapper.strings.selectSchemaType + '</h3>';
            
            // Top suggestions
            if (suggestions && suggestions.length > 0) {
                html += '<h4>' + acfSchemaMapper.strings.topSuggestions + '</h4>';
                html += '<div class="asf-suggestions">';
                
                suggestions.slice(0, 3).forEach(function(suggestion, index) {
                    var confidenceClass = AcfSchemaMapper.getConfidenceClass(suggestion.confidence);
                    var selected = index === 0 ? ' selected' : '';
                    
                    html += '<div class="asf-suggestion' + selected + '" data-type="' + suggestion.type + '">';
                    html += '<div class="asf-suggestion-header">';
                    html += '<span class="asf-suggestion-title">' + suggestion.label + '</span>';
                    html += '<span class="asf-confidence ' + confidenceClass + '">' + Math.round(suggestion.confidence) + '%</span>';
                    html += '</div>';
                    html += '<div class="asf-suggestion-description">' + suggestion.description + '</div>';
                    html += '<div class="asf-suggestion-reason">' + acfSchemaMapper.strings.reason + ': ' + suggestion.reason + '</div>';
                    html += '</div>';
                });
                
                html += '</div>';
                
                // "Or" separator
                html += '<div class="asf-separator"><span>' + acfSchemaMapper.strings.or + '</span></div>';
            }
            
            // Schema search and browser
            html += '<div class="asf-schema-search-section">';
            html += '<h4>' + acfSchemaMapper.strings.searchAllTypes + '</h4>';
            html += '<div class="asf-schema-search-box">';
            html += '<input type="text" id="asf-schema-type-search" placeholder="' + acfSchemaMapper.strings.searchPlaceholder + '" />';
            html += '<button class="button" id="asf-browse-schemas">' + acfSchemaMapper.strings.browseAllTypes + '</button>';
            html += '</div>';
            html += '<div id="asf-search-results"></div>';
            html += '</div>';
            
            // Selected schema display
            html += '<div class="asf-selected-schema">';
            html += '<h4>' + acfSchemaMapper.strings.selectedSchema + '</h4>';
            html += '<div id="asf-selected-schema-info">';
            if (suggestions && suggestions.length > 0) {
                // Show first suggestion as default
                var topSuggestion = suggestions[0];
                html += '<div class="asf-selected-info">';
                html += '<strong>' + topSuggestion.label + '</strong>';
                html += '<span class="asf-schema-url">(' + topSuggestion.type + ')</span>';
                html += '<p>' + topSuggestion.description + '</p>';
                html += '</div>';
            } else {
                html += '<p class="asf-no-selection">' + acfSchemaMapper.strings.noSchemaSelected + '</p>';
            }
            html += '</div>';
            html += '</div>';
            
            html += '</div>'; // End step 1
            
            // Step 2: Field Mapping (initially hidden)
            html += '<div class="asf-step asf-step-2" style="display: none;">';
            html += '<h3><span class="asf-step-number">2</span> ' + acfSchemaMapper.strings.mapFields + '</h3>';
            html += '<div id="asf-field-analysis"></div>';
            html += '</div>';
            
            // Navigation buttons
            html += '<div class="asf-mapping-actions">';
            html += '<button class="button button-primary button-large" id="asf-analyze-fields"';
            if (!suggestions || suggestions.length === 0) {
                html += ' disabled';
            }
            html += '>' + acfSchemaMapper.strings.continueToMapping + '</button>';
            html += '<button class="button button-primary button-large" id="asf-save-mapping" style="display: none;">' + acfSchemaMapper.strings.saveMapping + '</button>';
            html += '<button class="button button-large" id="asf-preview-schema" style="display: none;">' + acfSchemaMapper.strings.previewSchema + '</button>';
            html += '<button class="button button-large" id="asf-back-to-selection" style="display: none;">' + acfSchemaMapper.strings.backToSelection + '</button>';
            html += '</div>';
            
            html += '</div>'; // End mapping interface
            
            $('#asf-mapping-content').html(html);
            
            // Bind new events
            $(document).on('click', '#asf-analyze-fields', function() {
                AcfSchemaMapper.analyzeFields(postType);
            });
            
            $(document).on('click', '#asf-save-mapping', function() {
                AcfSchemaMapper.saveMapping(postType);
            });
            
            $(document).on('click', '#asf-preview-schema', function() {
                AcfSchemaMapper.previewSchema(postType);
            });
            
            $(document).on('click', '#asf-back-to-selection', function() {
                AcfSchemaMapper.showStep(1);
            });
            
            // Schema search functionality
            $(document).on('input', '#asf-schema-type-search', function() {
                AcfSchemaMapper.searchSchemaTypesInModal($(this).val());
            });
            
            $(document).on('click', '#asf-browse-schemas', function() {
                AcfSchemaMapper.openSchemaBrowser();
            });
            
            $(document).on('click', '.asf-search-result', function() {
                AcfSchemaMapper.selectSchemaFromSearch($(this));
            });
            
            // Auto-select first suggestion
            if (suggestions && suggestions.length > 0) {
                $('#asf-analyze-fields').prop('disabled', false);
            }
        },
        
        selectSuggestion: function(e) {
            e.preventDefault();
            
            $('.asf-suggestion').removeClass('selected');
            $(this).addClass('selected');
            
            var selectedType = $(this).data('type');
            var selectedLabel = $(this).find('.asf-suggestion-title').text();
            var selectedDescription = $(this).find('.asf-suggestion-description').text();
            
            AcfSchemaMapper.updateSelectedSchema(selectedType, selectedLabel, selectedDescription);
            $('#asf-analyze-fields').prop('disabled', false);
        },
        
        updateSelectedSchema: function(type, label, description) {
            var html = '<div class="asf-selected-info">';
            html += '<strong>' + label + '</strong>';
            html += '<span class="asf-schema-url">(' + type + ')</span>';
            html += '<p>' + description + '</p>';
            html += '</div>';
            
            $('#asf-selected-schema-info').html(html);
        },
        
        searchSchemaTypesInModal: function(query) {
            if (!query || query.length < 2) {
                $('#asf-search-results').html('').hide();
                return;
            }
            
            var data = {
                action: 'acf_schema_mapper_search_schema_types',
                query: query,
                limit: 10,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success && response.data.length > 0) {
                        AcfSchemaMapper.renderSearchResults(response.data);
                    } else {
                        $('#asf-search-results').html('<p class="asf-no-results">' + acfSchemaMapper.strings.noResults + '</p>').show();
                    }
                })
                .fail(function() {
                    $('#asf-search-results').html('<p class="asf-error">' + acfSchemaMapper.strings.searchError + '</p>').show();
                });
        },
        
        renderSearchResults: function(results) {
            var html = '<div class="asf-search-results-list">';
            
            results.forEach(function(result) {
                var confidenceClass = AcfSchemaMapper.getConfidenceClass(result.score || 100);
                html += '<div class="asf-search-result" data-type="' + result.name + '">';
                html += '<div class="asf-result-header">';
                html += '<span class="asf-result-title">' + result.label + '</span>';
                if (result.score) {
                    html += '<span class="asf-confidence ' + confidenceClass + '">' + Math.round(result.score) + '%</span>';
                }
                html += '</div>';
                html += '<div class="asf-result-description">' + (result.description || '') + '</div>';
                html += '</div>';
            });
            
            html += '</div>';
            
            $('#asf-search-results').html(html).show();
        },
        
        selectSchemaFromSearch: function($element) {
            var selectedType = $element.data('type');
            var selectedLabel = $element.find('.asf-result-title').text();
            var selectedDescription = $element.find('.asf-result-description').text();
            
            // Clear suggestions selection
            $('.asf-suggestion').removeClass('selected');
            
            // Update selected schema display
            AcfSchemaMapper.updateSelectedSchema(selectedType, selectedLabel, selectedDescription);
            
            // Hide search results
            $('#asf-search-results').hide();
            $('#asf-schema-type-search').val('');
            
            // Enable continue button
            $('#asf-analyze-fields').prop('disabled', false);
        },
        
        openSchemaBrowser: function() {
            // Open schema browser in a new tab/window
            var browserUrl = acfSchemaMapper.adminUrl + 'admin.php?page=acf-schema-browser';
            window.open(browserUrl, '_blank');
        },
        
        showStep: function(stepNumber) {
            $('.asf-step').hide();
            $('.asf-step-' + stepNumber).show();
            
            if (stepNumber === 1) {
                $('#asf-analyze-fields').show();
                $('#asf-save-mapping, #asf-preview-schema, #asf-back-to-selection').hide();
            } else if (stepNumber === 2) {
                $('#asf-analyze-fields').hide();
                $('#asf-save-mapping, #asf-preview-schema, #asf-back-to-selection').show();
            }
        },
        
        getSelectedSchemaType: function() {
            // Check if a suggestion is selected
            var selectedSuggestion = $('.asf-suggestion.selected');
            if (selectedSuggestion.length > 0) {
                return selectedSuggestion.data('type');
            }
            
            // Check if a schema was selected from search
            var selectedInfo = $('#asf-selected-schema-info .asf-selected-info');
            if (selectedInfo.length > 0) {
                var schemaUrl = selectedInfo.find('.asf-schema-url').text();
                // Extract type name from (TypeName) format
                var match = schemaUrl.match(/\(([^)]+)\)/);
                return match ? match[1] : null;
            }
            
            return null;
        },
        
        analyzeFields: function(postType) {
            var selectedType = AcfSchemaMapper.getSelectedSchemaType();
            
            if (!selectedType) {
                AcfSchemaMapper.showError(acfSchemaMapper.strings.selectSchemaFirst);
                return;
            }
            
            $('#asf-analyze-fields').prop('disabled', true).text(acfSchemaMapper.strings.analyzing);
            
            var data = {
                action: 'acf_schema_mapper_analyze_cpt_fields',
                post_type: postType,
                schema_type: selectedType,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.renderFieldAnalysis(response.data);
                        AcfSchemaMapper.showStep(2);
                    } else {
                        AcfSchemaMapper.showError(response.data.message);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                })
                .always(function() {
                    $('#asf-analyze-fields').prop('disabled', false).text(acfSchemaMapper.strings.continueToMapping);
                });
        },
        
        renderFieldAnalysis: function(analysis) {
            // Store analysis data for later use
            AcfSchemaMapper.currentAnalysis = analysis;
            
            var html = '<div class="asf-analysis-summary">';
            html += '<p><strong>' + acfSchemaMapper.strings.analysisResults + '</strong></p>';
            html += '<p>' + analysis.total_fields + ' ' + acfSchemaMapper.strings.totalFields + ', ';
            html += analysis.mappable_fields + ' ' + acfSchemaMapper.strings.mappableFields + '</p>';
            
            if (analysis.recommendations.quality_score) {
                html += '<p>' + acfSchemaMapper.strings.qualityScore + ': ' + analysis.recommendations.quality_score + '%</p>';
            }
            
            html += '</div>';
            
            // Field mapping controls
            html += '<div class="asf-field-mappings">';
            html += '<h4>' + acfSchemaMapper.strings.fieldMappings + '</h4>';
            
            // Render all analyzable fields with controls
            Object.keys(analysis.field_analysis).forEach(function(fieldKey) {
                var fieldData = analysis.field_analysis[fieldKey];
                html += AcfSchemaMapper.renderFieldMappingControl(fieldKey, fieldData);
            });
            
            html += '</div>';
            
            // Missing important fields
            if (analysis.recommendations.missing_fields.length > 0) {
                html += '<h4>' + acfSchemaMapper.strings.missingFields + '</h4>';
                html += '<div class="asf-missing-fields">';
                html += '<p>' + acfSchemaMapper.strings.missingFieldsDesc + '</p>';
                html += '<ul>';
                
                analysis.recommendations.missing_fields.forEach(function(field) {
                    html += '<li><strong>' + field.property + '</strong> - ' + field.description + '</li>';
                });
                
                html += '</ul>';
                html += '</div>';
            }
            
            $('#asf-field-analysis').html(html);
            
            // Initialize field mapping controls
            AcfSchemaMapper.initFieldMappingControls();
        },
        
        renderFieldMappingControl: function(fieldKey, fieldData) {
            var html = '<div class="asf-field-mapping-control" data-field-key="' + fieldKey + '">';
            
            // Field header
            html += '<div class="asf-field-control-header">';
            html += '<div class="asf-field-info">';
            html += '<span class="asf-field-name">' + fieldData.field_name + '</span>';
            html += '<span class="asf-field-type">' + fieldData.field_type + '</span>';
            if (fieldData.required) {
                html += '<span class="asf-field-required">Required</span>';
            }
            html += '</div>';
            html += '<div class="asf-field-toggle">';
            html += '<label>';
            var checked = fieldData.suggestions.length > 0 && fieldData.suggestions[0].confidence > 70 ? 'checked' : '';
            html += '<input type="checkbox" class="asf-field-enabled" ' + checked + '> ';
            html += acfSchemaMapper.strings.mapThisField;
            html += '</label>';
            html += '</div>';
            html += '</div>';
            
            // Mapping controls (initially hidden if not enabled)
            var controlsStyle = checked ? '' : 'style="display: none;"';
            html += '<div class="asf-field-controls" ' + controlsStyle + '>';
            
            // Property selection
            html += '<div class="asf-control-row">';
            html += '<label>' + acfSchemaMapper.strings.mapToProperty + '</label>';
            html += '<select class="asf-property-select">';
            html += '<option value="">' + acfSchemaMapper.strings.selectProperty + '</option>';
            
            // Add suggestions as options
            if (fieldData.suggestions.length > 0) {
                html += '<optgroup label="' + acfSchemaMapper.strings.suggestedProperties + '">';
                fieldData.suggestions.forEach(function(suggestion) {
                    var selected = suggestion.confidence > 70 ? 'selected' : '';
                    html += '<option value="' + suggestion.property + '" ' + selected + '>';
                    html += suggestion.property + ' (' + Math.round(suggestion.confidence) + '%)';
                    html += '</option>';
                });
                html += '</optgroup>';
            }
            
            html += '<optgroup label="' + acfSchemaMapper.strings.allProperties + '">';
            html += '<option value="custom">' + acfSchemaMapper.strings.customProperty + '</option>';
            html += '</optgroup>';
            html += '</select>';
            html += '</div>';
            
            // Custom property input (hidden by default)
            html += '<div class="asf-control-row asf-custom-property" style="display: none;">';
            html += '<label>' + acfSchemaMapper.strings.customPropertyName + '</label>';
            html += '<input type="text" class="asf-custom-property-input" placeholder="propertyName">';
            html += '</div>';
            
            // Transform options
            html += '<div class="asf-control-row">';
            html += '<label>' + acfSchemaMapper.strings.transformOptions + '</label>';
            html += '<select class="asf-transform-select">';
            html += '<option value="default">' + acfSchemaMapper.strings.defaultTransform + '</option>';
            html += AcfSchemaMapper.getTransformOptions(fieldData.field_type);
            html += '</select>';
            html += '</div>';
            
            html += '</div>'; // End controls
            html += '</div>'; // End control
            
            return html;
        },
        
        getTransformOptions: function(fieldType) {
            var options = '';
            
            switch (fieldType) {
                case 'image':
                    options += '<option value="url">URL only</option>';
                    options += '<option value="image_object">ImageObject</option>';
                    break;
                case 'date_picker':
                    options += '<option value="iso_date">ISO Date (YYYY-MM-DD)</option>';
                    options += '<option value="iso_datetime">ISO DateTime</option>';
                    break;
                case 'url':
                    options += '<option value="add_protocol">Add https:// if missing</option>';
                    break;
                case 'relationship':
                case 'post_object':
                    options += '<option value="reference">Reference (@id)</option>';
                    options += '<option value="embed">Embed object</option>';
                    options += '<option value="url">URL only</option>';
                    break;
                case 'taxonomy':
                    options += '<option value="name">Term name</option>';
                    options += '<option value="url">Term URL</option>';
                    options += '<option value="object">Term object</option>';
                    break;
                case 'number':
                    options += '<option value="integer">Integer</option>';
                    options += '<option value="float">Float</option>';
                    options += '<option value="currency">Currency format</option>';
                    break;
            }
            
            return options;
        },
        
        initFieldMappingControls: function() {
            // Field enable/disable
            $(document).on('change', '.asf-field-enabled', function() {
                var $controls = $(this).closest('.asf-field-mapping-control').find('.asf-field-controls');
                if ($(this).is(':checked')) {
                    $controls.slideDown();
                } else {
                    $controls.slideUp();
                }
            });
            
            // Property selection
            $(document).on('change', '.asf-property-select', function() {
                var $customRow = $(this).closest('.asf-field-controls').find('.asf-custom-property');
                if ($(this).val() === 'custom') {
                    $customRow.show();
                } else {
                    $customRow.hide();
                }
            });
            
            // Load available properties for the current schema type
            AcfSchemaMapper.loadSchemaProperties();
        },
        
        loadSchemaProperties: function() {
            var selectedType = AcfSchemaMapper.getSelectedSchemaType();
            if (!selectedType) return;
            
            var data = {
                action: 'acf_schema_mapper_get_type_properties',
                type: selectedType,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.updatePropertySelects(response.data.properties);
                    }
                });
        },
        
        updatePropertySelects: function(properties) {
            $('.asf-property-select').each(function() {
                var $select = $(this);
                var currentValue = $select.val();
                var $allPropsGroup = $select.find('optgroup').last();
                
                // Clear existing "all properties" options except custom
                $allPropsGroup.find('option:not([value="custom"])').remove();
                
                // Add all available properties
                Object.keys(properties).forEach(function(propName) {
                    var prop = properties[propName];
                    if (!$select.find('option[value="' + propName + '"]').length) {
                        $allPropsGroup.prepend('<option value="' + propName + '">' + prop.label + '</option>');
                    }
                });
                
                // Restore selected value
                $select.val(currentValue);
            });
        },
        
        saveMapping: function(postType) {
            var selectedType = AcfSchemaMapper.getSelectedSchemaType();
            
            if (!selectedType) {
                AcfSchemaMapper.showError(acfSchemaMapper.strings.selectSchemaFirst);
                return;
            }
            
            // Collect field mappings from user selections
            var fieldMappings = {};
            
            $('.asf-field-mapping-control').each(function() {
                var $control = $(this);
                var fieldKey = $control.data('field-key');
                var $enabled = $control.find('.asf-field-enabled');
                
                if ($enabled.is(':checked')) {
                    var property = $control.find('.asf-property-select').val();
                    var customProperty = $control.find('.asf-custom-property-input').val();
                    var transform = $control.find('.asf-transform-select').val();
                    var fieldData = AcfSchemaMapper.currentAnalysis.field_analysis[fieldKey];
                    
                    // Use custom property if specified
                    if (property === 'custom' && customProperty) {
                        property = customProperty;
                    }
                    
                    if (property && property !== 'custom') {
                        fieldMappings[fieldKey] = {
                            property: property,
                            field_type: fieldData.field_type,
                            transform: {
                                type: transform,
                                options: AcfSchemaMapper.getTransformOptionsForType(transform, fieldData.field_type)
                            }
                        };
                    }
                }
            });
            
            if (Object.keys(fieldMappings).length === 0) {
                AcfSchemaMapper.showError(acfSchemaMapper.strings.noFieldsMapped);
                return;
            }
            
            $('#asf-save-mapping').prop('disabled', true).text(acfSchemaMapper.strings.saving);
            
            var data = {
                action: 'acf_schema_mapper_save_mapping',
                post_type: postType,
                schema_type: selectedType,
                field_mappings: fieldMappings,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.showSuccess(response.data.message);
                        AcfSchemaMapper.closeModal();
                        location.reload(); // Refresh to show updated status
                    } else {
                        AcfSchemaMapper.showError(response.data.message);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                })
                .always(function() {
                    $('#asf-save-mapping').prop('disabled', false).text(acfSchemaMapper.strings.saveMapping);
                });
        },
        
        getTransformOptionsForType: function(transformType, fieldType) {
            var options = {};
            
            switch (transformType) {
                case 'image_object':
                    options.return_format = 'image_object';
                    break;
                case 'iso_date':
                    options.format = 'Y-m-d';
                    break;
                case 'iso_datetime':
                    options.format = 'c';
                    break;
                case 'add_protocol':
                    options.add_protocol = true;
                    break;
                case 'reference':
                    options.return_format = 'reference';
                    break;
                case 'embed':
                    options.return_format = 'embed';
                    break;
                case 'currency':
                    options.decimal_places = 2;
                    break;
            }
            
            return options;
        },
        
        previewSchema: function(postType) {
            var selectedType = AcfSchemaMapper.getSelectedSchemaType();
            
            if (!selectedType) {
                AcfSchemaMapper.showError(acfSchemaMapper.strings.selectSchemaFirst);
                return;
            }
            
            // Collect current field mappings
            var fieldMappings = {};
            $('.asf-field-mapping-control').each(function() {
                var $control = $(this);
                var fieldKey = $control.data('field-key');
                var $enabled = $control.find('.asf-field-enabled');
                
                if ($enabled.is(':checked')) {
                    var property = $control.find('.asf-property-select').val();
                    var customProperty = $control.find('.asf-custom-property-input').val();
                    var transform = $control.find('.asf-transform-select').val();
                    var fieldData = AcfSchemaMapper.currentAnalysis.field_analysis[fieldKey];
                    
                    if (property === 'custom' && customProperty) {
                        property = customProperty;
                    }
                    
                    if (property && property !== 'custom') {
                        fieldMappings[fieldKey] = {
                            property: property,
                            field_type: fieldData.field_type,
                            transform: {
                                type: transform,
                                options: AcfSchemaMapper.getTransformOptionsForType(transform, fieldData.field_type)
                            }
                        };
                    }
                }
            });
            
            // Get a sample post ID
            var data = {
                action: 'acf_schema_mapper_get_sample_post',
                post_type: postType,
                nonce: acfSchemaMapper.nonce
            };
            
            $('#asf-preview-schema').prop('disabled', true).text(acfSchemaMapper.strings.generating);
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success && response.data.post_id) {
                        AcfSchemaMapper.generateSchemaPreview(response.data.post_id, selectedType, fieldMappings, postType);
                    } else {
                        AcfSchemaMapper.showError(acfSchemaMapper.strings.noSamplePost);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                })
                .always(function() {
                    $('#asf-preview-schema').prop('disabled', false).text(acfSchemaMapper.strings.previewSchema);
                });
        },
        
        generateSchemaPreview: function(postId, schemaType, fieldMappings, postType) {
            var data = {
                action: 'acf_schema_mapper_get_schema_preview',
                post_id: postId,
                schema_type: schemaType,
                field_mappings: fieldMappings,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.showSchemaPreview(response.data, postType);
                    } else {
                        AcfSchemaMapper.showError(response.data.message || acfSchemaMapper.strings.previewFailed);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                });
        },
        
        showSchemaPreview: function(previewData, postType) {
            var html = '<div class="asf-schema-preview">';
            html += '<h3>' + acfSchemaMapper.strings.schemaPreview + '</h3>';
            
            // Validation status
            if (previewData.validation) {
                if (previewData.validation.valid) {
                    html += '<div class="notice notice-success inline"><p><strong>✓ ' + acfSchemaMapper.strings.validationPassed + '</strong></p></div>';
                } else {
                    html += '<div class="notice notice-error inline"><p><strong>✗ ' + acfSchemaMapper.strings.validationFailed + '</strong></p>';
                    if (previewData.validation.errors && previewData.validation.errors.length > 0) {
                        html += '<ul style="margin-top: 10px;">';
                        previewData.validation.errors.forEach(function(error) {
                            html += '<li>' + error + '</li>';
                        });
                        html += '</ul>';
                    }
                    html += '</div>';
                }
                
                if (previewData.validation.warnings && previewData.validation.warnings.length > 0) {
                    html += '<div class="notice notice-warning inline"><p><strong>' + acfSchemaMapper.strings.warnings + ':</strong></p>';
                    html += '<ul>';
                    previewData.validation.warnings.forEach(function(warning) {
                        html += '<li>' + warning + '</li>';
                    });
                    html += '</ul></div>';
                }
            }
            
            // Schema output
            html += '<h4>' + acfSchemaMapper.strings.generatedJsonLd + '</h4>';
            html += '<div class="asf-json-preview">';
            html += '<textarea readonly rows="20" style="width: 100%; font-family: monospace; font-size: 12px;">';
            html += previewData.json || JSON.stringify(previewData.schema, null, 2);
            html += '</textarea>';
            html += '</div>';
            
            // Action buttons
            html += '<div class="asf-preview-actions" style="margin-top: 15px;">';
            html += '<button class="button" id="asf-copy-json">' + acfSchemaMapper.strings.copyJson + '</button>';
            html += '<button class="button" id="asf-test-google">' + acfSchemaMapper.strings.testInGoogle + '</button>';
            html += '<button class="button button-primary" id="asf-save-and-close">' + acfSchemaMapper.strings.saveAndClose + '</button>';
            html += '</div>';
            
            html += '</div>';
            
            // Replace the modal content with preview
            $('#asf-mapping-content').html(html);
            $('#asf-modal-title').text(acfSchemaMapper.strings.schemaPreview + ' - ' + postType);
            
            // Bind preview actions
            $(document).on('click', '#asf-copy-json', function() {
                AcfSchemaMapper.copyJsonToClipboard();
            });
            
            $(document).on('click', '#asf-test-google', function() {
                AcfSchemaMapper.testInGoogleRichResults(previewData.json);
            });
            
            $(document).on('click', '#asf-save-and-close', function() {
                AcfSchemaMapper.saveMapping(postType);
            });
        },
        
        copyJsonToClipboard: function() {
            var $textarea = $('.asf-json-preview textarea');
            $textarea.select();
            document.execCommand('copy');
            AcfSchemaMapper.showSuccess(acfSchemaMapper.strings.jsonCopied);
        },
        
        testInGoogleRichResults: function(jsonLd) {
            // Open Google Rich Results Test with the JSON-LD
            var testUrl = 'https://search.google.com/test/rich-results?utm_campaign=sdtt&utm_medium=code';
            
            // Create a form to POST the JSON-LD to Google's test tool
            var form = $('<form method="post" action="' + testUrl + '" target="_blank">');
            form.append('<input type="hidden" name="code_snippet" value="' + encodeURIComponent(jsonLd) + '">');
            $('body').append(form);
            form.submit();
            form.remove();
        },
        
        testSchema: function(e) {
            e.preventDefault();
            
            var $btn = $(this);
            var postType = $btn.data('post-type');
            
            $btn.prop('disabled', true).text(acfSchemaMapper.strings.testing);
            
            var data = {
                action: 'acf_schema_mapper_test_schema',
                post_type: postType,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.showSchemaTest(response.data);
                    } else {
                        AcfSchemaMapper.showError(response.data.message);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                })
                .always(function() {
                    $btn.prop('disabled', false).text(acfSchemaMapper.strings.testSchema);
                });
        },
        
        showSchemaTest: function(data) {
            var html = '<div class="asf-schema-test">';
            html += '<h3>' + acfSchemaMapper.strings.schemaTest + '</h3>';
            html += '<p><strong>' + acfSchemaMapper.strings.testedPost + ':</strong> ' + data.post_title + '</p>';
            html += '<p><a href="' + data.post_url + '" target="_blank">' + acfSchemaMapper.strings.viewPost + '</a></p>';
            
            // Validation results
            if (data.validation.valid) {
                html += '<div class="notice notice-success"><p>' + acfSchemaMapper.strings.validationPassed + '</p></div>';
            } else {
                html += '<div class="notice notice-error"><p>' + acfSchemaMapper.strings.validationFailed + '</p>';
                if (data.validation.errors.length > 0) {
                    html += '<ul>';
                    data.validation.errors.forEach(function(error) {
                        html += '<li>' + error + '</li>';
                    });
                    html += '</ul>';
                }
                html += '</div>';
            }
            
            if (data.validation.warnings.length > 0) {
                html += '<div class="notice notice-warning"><p>' + acfSchemaMapper.strings.warnings + ':</p>';
                html += '<ul>';
                data.validation.warnings.forEach(function(warning) {
                    html += '<li>' + warning + '</li>';
                });
                html += '</ul></div>';
            }
            
            // Schema output
            html += '<h4>' + acfSchemaMapper.strings.generatedSchema + '</h4>';
            html += '<pre style="background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto; max-height: 400px;">';
            html += JSON.stringify(data.schema, null, 2);
            html += '</pre>';
            
            html += '</div>';
            
            $('#asf-mapping-content').html(html);
            $('#asf-mapping-modal').show();
        },
        
        updateDefinitions: function(e) {
            e.preventDefault();
            
            var $btn = $(this);
            $btn.prop('disabled', true).text(acfSchemaMapper.strings.updating);
            
            var data = {
                action: 'acf_schema_mapper_update_definitions',
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.showSuccess(response.data.message);
                    } else {
                        AcfSchemaMapper.showError(response.data.message);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                })
                .always(function() {
                    $btn.prop('disabled', false).text(acfSchemaMapper.strings.updateDefinitions);
                });
        },
        
        closeModal: function() {
            $('#asf-mapping-modal').hide();
        },
        
        // Schema Browser functionality
        initBrowser: function() {
            if ($('.asf-browser').length === 0) {
                return;
            }
            
            // Initially hide all category lists
            $('.asf-type-list').hide();
        },
        
        toggleCategory: function(e) {
            e.preventDefault();
            
            var $toggle = $(this);
            var $list = $toggle.next('.asf-type-list');
            
            $list.slideToggle(300);
        },
        
        showTypeDetails: function(e) {
            e.preventDefault();
            
            var $link = $(this);
            var typeName = $link.data('type');
            
            $('#asf-type-details').html('<div class="asf-loading">' + acfSchemaMapper.strings.loading + '</div>');
            
            var data = {
                action: 'acf_schema_mapper_get_type_properties',
                type: typeName,
                nonce: acfSchemaMapper.nonce
            };
            
            $.post(acfSchemaMapper.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        AcfSchemaMapper.renderTypeDetails(typeName, response.data);
                    } else {
                        AcfSchemaMapper.showError(response.data.message);
                    }
                })
                .fail(function() {
                    AcfSchemaMapper.showError(acfSchemaMapper.strings.error);
                });
        },
        
        renderTypeDetails: function(typeName, data) {
            var html = '<div class="asf-type-details">';
            
            html += '<div class="asf-type-header">';
            html += '<h2 class="asf-type-title">' + typeName + '</h2>';
            html += '<a href="https://schema.org/' + typeName + '" target="_blank" class="asf-type-url">https://schema.org/' + typeName + '</a>';
            
            if (data.hierarchy && data.hierarchy.length > 1) {
                html += '<div class="asf-hierarchy" style="margin-top: 10px;">';
                html += '<strong>' + acfSchemaMapper.strings.hierarchy + ':</strong> ';
                html += data.hierarchy.reverse().join(' → ');
                html += '</div>';
            }
            
            html += '</div>';
            
            if (data.properties && Object.keys(data.properties).length > 0) {
                html += '<div class="asf-properties-section">';
                html += '<h4>' + acfSchemaMapper.strings.properties + ' (' + Object.keys(data.properties).length + ')</h4>';
                html += '<div class="asf-property-list">';
                
                Object.keys(data.properties).slice(0, 20).forEach(function(propName) { // Limit to first 20 for performance
                    var prop = data.properties[propName];
                    html += '<div class="asf-property">';
                    html += '<div class="asf-property-name">' + prop.label + '</div>';
                    html += '<div class="asf-property-description">' + prop.description + '</div>';
                    
                    if (prop.expected_types && prop.expected_types.length > 0) {
                        html += '<div class="asf-property-types"><strong>' + acfSchemaMapper.strings.expectedTypes + ':</strong> ' + prop.expected_types.join(', ') + '</div>';
                    }
                    
                    html += '</div>';
                });
                
                if (Object.keys(data.properties).length > 20) {
                    html += '<p style="text-align: center; margin-top: 20px; color: #666;">';
                    html += '... ' + acfSchemaMapper.strings.andMore + ' ' + (Object.keys(data.properties).length - 20) + ' ' + acfSchemaMapper.strings.moreProperties;
                    html += '</p>';
                }
                
                html += '</div>';
                html += '</div>';
            }
            
            html += '</div>';
            
            $('#asf-type-details').html(html);
        },
        
        searchSchemaTypes: function() {
            var query = $(this).val().toLowerCase();
            
            if (query.length < 2) {
                $('.asf-type-list li').show();
                return;
            }
            
            $('.asf-type-list li').each(function() {
                var $li = $(this);
                var text = $li.text().toLowerCase();
                
                if (text.indexOf(query) !== -1) {
                    $li.show();
                } else {
                    $li.hide();
                }
            });
        },
        
        // Utility functions
        getConfidenceClass: function(confidence) {
            if (confidence >= 80) return 'high';
            if (confidence >= 60) return 'medium';
            return 'low';
        },
        
        showSuccess: function(message) {
            this.showNotice(message, 'success');
        },
        
        showError: function(message) {
            this.showNotice(message, 'error');
        },
        
        showNotice: function(message, type) {
            var html = '<div class="notice notice-' + type + ' is-dismissible">';
            html += '<p>' + message + '</p>';
            html += '<button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>';
            html += '</div>';
            
            $('.wrap > h1').after(html);
            
            // Auto-dismiss after 5 seconds
            setTimeout(function() {
                $('.notice').fadeOut();
            }, 5000);
        }
    };
    
    // Initialize when document is ready
    $(document).ready(function() {
        AcfSchemaMapper.init();
    });
    
    // Add strings that might be missing
    if (typeof acfSchemaMapper.strings === 'undefined') {
        acfSchemaMapper.strings = {};
    }
    
    // Default strings
    var defaultStrings = {
        editMapping: 'Edit Schema Mapping',
        createMapping: 'Create Schema Mapping',
        selectSchemaType: 'Select Schema Type',
        topSuggestions: 'Top Suggestions',
        reason: 'Reason',
        or: 'OR',
        searchAllTypes: 'Search All Schema Types',
        searchPlaceholder: 'Type to search 800+ schema types...',
        browseAllTypes: 'Browse All Types',
        selectedSchema: 'Selected Schema',
        noSchemaSelected: 'No schema type selected',
        continueToMapping: 'Continue to Field Mapping',
        mapFields: 'Map Fields',
        reviewAndSave: 'Review & Save',
        backToSelection: 'Back to Selection',
        analyzeFields: 'Analyze Fields',
        analyzing: 'Analyzing...',
        saveMapping: 'Save Mapping',
        saving: 'Saving...',
        previewSchema: 'Preview Schema',
        testSchema: 'Test Schema',
        testing: 'Testing...',
        updateDefinitions: 'Update Schema.org Definitions',
        updating: 'Updating...',
        selectSchemaFirst: 'Please select a schema type first',
        noResults: 'No matching schema types found',
        searchError: 'Error searching schema types',
        analysisResults: 'Analysis Results',
        totalFields: 'total fields',
        mappableFields: 'mappable fields',
        qualityScore: 'Quality Score',
        autoMappable: 'Auto-mappable Fields',
        reviewNeeded: 'Fields Needing Review',
        missingFields: 'Missing Important Fields',
        missingFieldsDesc: 'These important properties for this schema type don\'t have corresponding fields:',
        schemaTest: 'Schema Test Results',
        testedPost: 'Tested Post',
        viewPost: 'View Post',
        generatedSchema: 'Generated Schema',
        hierarchy: 'Hierarchy',
        properties: 'Properties',
        expectedTypes: 'Expected Types',
        andMore: 'and',
        moreProperties: 'more properties',
        warnings: 'Warnings',
        fieldMappings: 'Field Mappings',
        mapThisField: 'Map this field',
        mapToProperty: 'Map to Property',
        selectProperty: 'Select a property...',
        suggestedProperties: 'Suggested Properties',
        allProperties: 'All Properties',
        customProperty: 'Custom Property',
        customPropertyName: 'Custom Property Name',
        transformOptions: 'Transform Options',
        defaultTransform: 'Default',
        noFieldsMapped: 'Please map at least one field before saving',
        generating: 'Generating...',
        noSamplePost: 'No sample post found for preview',
        previewFailed: 'Failed to generate preview',
        schemaPreview: 'Schema Preview',
        generatedJsonLd: 'Generated JSON-LD',
        copyJson: 'Copy JSON',
        testInGoogle: 'Test in Google',
        saveAndClose: 'Save & Close',
        jsonCopied: 'JSON copied to clipboard!'
    };
    
    $.extend(acfSchemaMapper.strings, defaultStrings);
    
})(jQuery);