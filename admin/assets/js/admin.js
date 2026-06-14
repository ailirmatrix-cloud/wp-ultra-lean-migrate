/**
 * The Exporter Native AJAX Controller.
 * Handles single-request hypersonic export and import operations.
 */
jQuery( document ).ready( function( $ ) {
	'use strict';

	if ( typeof teAdmin === 'undefined' ) {
		return;
	}

	// Helpers
	function formatBytes( bytes ) {
		if ( ! bytes ) return '0 B';
		if ( bytes < 1024 ) return bytes + ' B';
		if ( bytes < 1048576 ) return ( bytes / 1024 ).toFixed( 1 ) + ' KB';
		if ( bytes < 1073741824 ) return ( bytes / 1048576 ).toFixed( 1 ) + ' MB';
		return ( bytes / 1073741824 ).toFixed( 2 ) + ' GB';
	}

	// === EXPORT WORKFLOW ===
	if ( $( '#te-start-export-btn' ).length ) {
		$( '#te-start-export-btn' ).on( 'click', function( e ) {
			e.preventDefault();
			const $btn = $( this );
			const $statusText = $( '#te-export-status-text' );
			const $statusPanel = $( '#te-export-status-panel' );
			const $downloadsWrap = $( '#te-export-downloads-wrap' );

			$btn.prop( 'disabled', true );
			$downloadsWrap.hide();
			$statusPanel.removeClass( 'te-status-panel--error te-status-panel--success' ).addClass( 'te-status-panel--info' );
			$statusText.html( 'Generating database dump and starting backup...' );

			function runExportChunk( nextIndex ) {
				$.ajax( {
					url: teAdmin.ajax_url,
					type: 'POST',
					data: {
						action: 'te_export_chunk',
						nonce: teAdmin.nonce,
						next_index: nextIndex
					},
					success: function( response ) {
						if ( response.success ) {
							if ( response.data && response.data.status === 'partial' ) {
								$statusText.html( 'Packing files... (' + response.data.percentage + '% complete)' );
								runExportChunk( response.data.next_index );
							} else {
								$statusPanel.removeClass( 'te-status-panel--info te-status-panel--error' ).addClass( 'te-status-panel--success' );
								$statusText.html( '<strong>✓ Backup generated successfully!</strong>' );
								
								if ( response.data ) {
									const dbSizeStr = formatBytes( response.data.db_size );
									const filesSizeStr = formatBytes( response.data.files_size );
									
									$downloadsWrap.find( 'a[download*="db.sql.gz"]' ).text( 'Download db.sql.gz (' + dbSizeStr + ')' );
									$downloadsWrap.find( 'a[download*="files.tar"]' ).text( 'Download files.tar (' + filesSizeStr + ')' );
								}
								
								$downloadsWrap.slideDown();
							}
						} else {
							const errMsg = response.data && response.data.error ? response.data.error : 'Unknown error occurred.';
							$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
							$statusText.html( '<strong>Error:</strong> ' + errMsg );
							$btn.prop( 'disabled', false );
						}
					},
					error: function( jqXHR ) {
						let resp = jqXHR.responseText ? jqXHR.responseText.substring(0, 500) : 'none';
						$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
						$statusText.html( '<strong>Error:</strong> AJAX request failed. Server said: ' + resp );
						$btn.prop( 'disabled', false );
					}
				} );
			}

			// Start export
			$.ajax( {
				url: teAdmin.ajax_url,
				type: 'POST',
				data: {
					action: 'te_start_export',
					nonce: teAdmin.nonce
				},
				success: function( response ) {
					if ( response.success ) {
						if ( response.data && response.data.status === 'partial' ) {
							$statusText.html( 'Building file inventory and packing files...' );
							runExportChunk( 0 );
						} else {
							// CLI pack finished instantly
							$statusPanel.removeClass( 'te-status-panel--info te-status-panel--error' ).addClass( 'te-status-panel--success' );
							$statusText.html( '<strong>✓ Backup generated successfully! (Native CLI)</strong>' );
							if ( response.data ) {
								const dbSizeStr = formatBytes( response.data.db_size );
								const filesSizeStr = formatBytes( response.data.files_size );
								$downloadsWrap.find( 'a[download*="db.sql.gz"]' ).text( 'Download db.sql.gz (' + dbSizeStr + ')' );
								$downloadsWrap.find( 'a[download*="files.tar"]' ).text( 'Download files.tar (' + filesSizeStr + ')' );
							}
							$downloadsWrap.slideDown();
						}
					} else {
						const errMsg = response.data && response.data.error ? response.data.error : 'Database dump failed.';
						$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
						$statusText.html( '<strong>Error:</strong> ' + errMsg );
						$btn.prop( 'disabled', false );
					}
				},
				error: function( jqXHR ) {
					let resp = jqXHR.responseText ? jqXHR.responseText.substring(0, 500) : 'none';
					$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
					$statusText.html( '<strong>Error:</strong> AJAX export start failed. Server said: ' + resp );
					$btn.prop( 'disabled', false );
				}
			} );
		} );
	}

	// === IMPORT WORKFLOW ===
	if ( $( '#te-check-files-btn' ).length || $( '#te-start-import-btn' ).length ) {
		
		function checkImportFiles() {
			const $statusText = $( '#te-import-status-text' );
			const $statusPanel = $( '#te-import-status-panel' );
			const $readyWrap = $( '#te-import-ready-wrap' );
			const $checkBtn = $( '#te-check-files-btn' );

			$checkBtn.prop( 'disabled', true );
			$statusPanel.removeClass( 'te-status-panel--error te-status-panel--success' ).addClass( 'te-status-panel--info' );
			$statusText.text( 'Checking for backup files in imports folder...' );

			$.ajax( {
				url: teAdmin.ajax_url,
				type: 'POST',
				data: {
					action: 'te_check_import_files',
					nonce: teAdmin.nonce
				},
				success: function( response ) {
					$checkBtn.prop( 'disabled', false );
					if ( response.success ) {
						const data = response.data;
						if ( data.db_exists && data.files_exists ) {
							$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--success' );
							$statusText.html( '<strong>✓ Ready for migration!</strong><br>Found both: db.sql.gz (' + formatBytes( data.db_size ) + ') and files.tar (' + formatBytes( data.files_size ) + ').' );
							$readyWrap.slideDown();
						} else {
							let missing = [];
							if ( ! data.db_exists ) missing.push( 'db.sql.gz' );
							if ( ! data.files_exists ) missing.push( 'files.tar' );
							
							$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
							$statusText.html( '<strong>Missing files:</strong> Upload ' + missing.join( ' and ' ) + ' directly to the folder below.' );
							$readyWrap.slideUp();
						}
					} else {
						const errMsg = response.data && response.data.error ? response.data.error : 'Unknown error checking files.';
						$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
						$statusText.html( '<strong>Error:</strong> ' + errMsg );
						$readyWrap.slideUp();
					}
				},
				error: function( jqXHR ) {
					let resp = jqXHR.responseText ? jqXHR.responseText.substring(0, 500) : 'none';
					$checkBtn.prop( 'disabled', false );
					$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
					$statusText.html( '<strong>Error:</strong> AJAX check request failed. Server said: ' + resp );
					$readyWrap.slideUp();
				}
			} );
		}

		// Check on load
		checkImportFiles();

		// Bind check button
		$( '#te-check-files-btn' ).on( 'click', function( e ) {
			e.preventDefault();
			checkImportFiles();
		} );

		// Bind start import button
		$( '#te-start-import-btn' ).on( 'click', function( e ) {
			e.preventDefault();
			if ( ! confirm( 'WARNING: Starting the import will overwrite your existing database and wp-content files. This cannot be undone. Are you sure you want to proceed?' ) ) {
				return;
			}

			const $btn = $( this );
			const $checkBtn = $( '#te-check-files-btn' );
			const $statusText = $( '#te-import-status-text' );
			const $statusPanel = $( '#te-import-status-panel' );
			const $oldUrlInput = $( '#te-import-old-url' );

			$btn.prop( 'disabled', true );
			$checkBtn.prop( 'disabled', true );
			$oldUrlInput.prop( 'disabled', true );

			$statusPanel.removeClass( 'te-status-panel--error te-status-panel--success' ).addClass( 'te-status-panel--info' );
			
			function failImport( msg ) {
				$checkBtn.prop( 'disabled', false );
				$btn.prop( 'disabled', false );
				$oldUrlInput.prop( 'disabled', false );
				$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--error' );
				$statusText.html( '<strong>Error:</strong> ' + msg );
			}

			// Step 1: Extract Files (Chunked)
			$statusText.html( '<strong>Step 1 of 3:</strong> Extracting files (this may take a few minutes)...' );
			
			function runFileExtraction( currentOffset ) {
				$.ajax( {
					url: teAdmin.ajax_url,
					type: 'POST',
					data: { action: 'te_import_files', nonce: teAdmin.nonce, offset: currentOffset },
					success: function( res1 ) {
						if ( ! res1.success ) return failImport( res1.data && res1.data.error ? res1.data.error : 'Files extraction failed.' );

						if ( res1.data && res1.data.status === 'partial' ) {
							$statusText.html( '<strong>Step 1 of 3:</strong> Extracting files... (Processed ' + formatBytes( res1.data.offset ) + ')' );
							// Run next chunk
							runFileExtraction( res1.data.offset );
							return;
						}

						// Step 2: Import Database
						$statusText.html( '<strong>Step 2 of 3:</strong> Importing database...' );
						$.ajax( {
							url: teAdmin.ajax_url,
							type: 'POST',
							data: { action: 'te_import_database', nonce: teAdmin.nonce },
							success: function( res2 ) {
								if ( ! res2.success ) return failImport( res2.data && res2.data.error ? res2.data.error : 'Database import failed.' );

								// Step 3: Search & Replace and Cleanup
								$statusText.html( '<strong>Step 3 of 3:</strong> Updating URLs and cleaning up...' );
								$.ajax( {
									url: teAdmin.ajax_url,
									type: 'POST',
									data: { action: 'te_import_finalize', nonce: teAdmin.nonce, old_url: $oldUrlInput.val() },
									success: function( res3 ) {
										if ( ! res3.success ) return failImport( res3.data && res3.data.error ? res3.data.error : 'Finalization failed.' );

										// Complete
										$checkBtn.prop( 'disabled', false );
										$statusPanel.removeClass( 'te-status-panel--info' ).addClass( 'te-status-panel--success' );
										$statusText.html( '<strong>✓ Import completed successfully!</strong><br>Your database was imported, files extracted, search-and-replace performed, and temp backup files cleaned up. Please log back in.' );
										$( '#te-import-ready-wrap' ).slideUp();
									},
									error: function( jqXHR ) { failImport( 'AJAX request failed during Step 3. Response: ' + (jqXHR.responseText || 'none') ); }
								});
							},
							error: function( jqXHR ) { failImport( 'AJAX request failed during Step 2. Response: ' + (jqXHR.responseText || 'none') ); }
						});
					},
					error: function( jqXHR ) { 
						let resp = jqXHR.responseText ? jqXHR.responseText.substring(0, 500) : 'none';
						failImport( 'AJAX request failed during Step 1. Server said: ' + resp ); 
					}
				});
			}

			// Start Extraction at byte 0
			runFileExtraction( 0 );
		} );
	}
} );
