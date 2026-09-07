<?php
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<div class="wrap sunplex-importer-wrapper">

    <div class="sunplex-tabs">
        <button class="sunplex-tab-btn active" data-tab="movies">
            <span class="dashicons dashicons-format-video"></span> Movies Importer
        </button>
        <button class="sunplex-tab-btn" data-tab="series">
            <span class="dashicons dashicons-desktop"></span> Series Manager
        </button>
    </div>

    <div class="sunplex-tab-content active" id="tab-movies">
        <div class="sunplex-grid-layout">

            <!-- LEFT: Bulk Movie URL Import (first) -->
            <div class="sunplex-card" style="padding:25px; border-radius:16px; border:1px solid #e2e8f0; background:#ffffff; box-shadow:0 4px 20px rgba(0,0,0,0.02); margin-bottom: 25px;">
                <h3 style="font-family:inherit; font-size:20px; font-weight:700; color:#0f172a; margin:0 0 20px 0; display:flex; align-items:center; gap:8px; border-bottom:1px solid #f1f5f9; padding-bottom:15px;">
                    <span class="dashicons dashicons-arrow-left-alt" style="color:#fb4c01; font-size:22px; width:22px; height:22px;"></span> 
                    Bulk Movie URL Import
                </h3>
                
                <!-- Quick Movie Link Generator Tool (Now at the Top) -->
                <div class="movie-link-generator-tool" style="margin-top:15px; margin-bottom:25px;">
                    <p style="margin:0 0 12px 0; font-size:14px; font-weight:700; color:#fb4c01; display:flex; align-items:center; gap:6px; font-family:inherit;">
                        <span class="dashicons dashicons-redo" style="transform:rotate(90deg) scaleY(-1); font-size:16px; width:16px; height:16px;"></span> 
                        Quick Movie Link Generator
                    </p>
                    <div style="background:#ffffff; padding:16px; border-radius:10px; border:1px dashed #cbd5e1; display:flex; flex-direction:column; gap:12px;">
                        <div style="display:grid; grid-template-columns: 2.3fr 1fr; gap:10px;">
                            <input type="text" id="gen-movie-name" placeholder="Movie Name (e.g. Scream 7)" style="font-size:13px; padding:10px 12px; height:40px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; font-family:inherit; color:#1e293b; box-sizing:border-box;">
                            <input type="number" id="gen-movie-year" placeholder="2026" style="font-size:13px; padding:10px 12px; height:40px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; font-family:inherit; color:#1e293b; box-sizing:border-box;">
                        </div>
                        <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:10px;">
                            <select id="gen-movie-lang" style="font-size:13px; height:40px; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                <option value="English">English</option>
                                <option value="Hindi">Hindi</option>
                                <option value="Bangla">Bangla</option>
                                <option value="South.Indian">South Indian</option>
                                <option value="Foreign">Foreign</option>
                                <option value="Others">Others</option>
                            </select>
                            <select id="gen-movie-audio" style="font-size:13px; height:40px; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                <option value="single">Single Audio</option>
                                <option value="dual">Dual Audio</option>
                                <option value="hindub">Hindi Dubbed</option>
                            </select>
                            <select id="gen-movie-quality" style="font-size:13px; height:40px; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                <option value="1080p">1080p</option>
                                <option value="Hall.Print">Hall.Print</option>
                            </select>
                        </div>
                        <div id="gen-movie-foreign-wrapper" style="display:none; width:100%;">
                            <select id="gen-movie-foreign-lang" style="width:100%; font-size:13px; height:40px; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                <option value="African">African Movies</option>
                                <option value="Arabic">Arabic Movies</option>
                                <option value="Argentina">Argentina Movies</option>
                                <option value="Belgium">Belgium Movies</option>
                                <option value="Brazilian">Brazilian Movies</option>
                                <option value="Canada">Canada Movies</option>
                                <option value="Chinese">Chinese Movies</option>
                                <option value="Denmark">Denmark Movies</option>
                                <option value="Egyptian">Egyptian Movies</option>
                                <option value="Filipino">Filipino Movies</option>
                                <option value="Finnish">Finnish Movies</option>
                                <option value="French">French Movies</option>
                                <option value="German">German Movies</option>
                                <option value="Iceland">Iceland Movies</option>
                                <option value="Indonesian">Indonesian Movies</option>
                                <option value="Irani">Irani Movies</option>
                                <option value="Ireland">Ireland Movies</option>
                                <option value="Italian">Italian Movies</option>
                                <option value="Japanese">Japanese Movies</option>
                                <option value="Kazakh">Kazakh Movies</option>
                                <option value="Korean">Korean Movies</option>
                                <option value="Latvian">Latvian Movies</option>
                                <option value="Malaysian">Malaysian Movies</option>
                                <option value="Mexican">Mexican Movies</option>
                                <option value="Netherlands">Netherlands Movies</option>
                                <option value="Norwegian">Norwegian Movies</option>
                                <option value="Pakistani">Pakistani Movies</option>
                                <option value="Polish">Polish Movies</option>
                                <option value="Portuguese">Portuguese Movies</option>
                                <option value="Punjabi">Punjabi Movies</option>
                                <option value="Russian">Russian Movies</option>
                                <option value="Spanish">Spanish Movies</option>
                                <option value="Sweden">Sweden Movies</option>
                                <option value="Thailand">Thailand Movies</option>
                                <option value="Turkish">Turkish Movies</option>
                                <option value="Ukraine">Ukraine Movies</option>
                                <option value="Uruguayan">Uruguayan Movies</option>
                                <option value="Vietnamese">Vietnamese Movies</option>
                            </select>
                        </div>
                        <div id="gen-movie-south-indian-wrapper" style="display:none; width:100%;">
                            <select id="gen-movie-south-indian-lang" style="width:100%; font-size:13px; height:40px; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                <option value="Tamil">Tamil Movies</option>
                                <option value="Telugu">Telugu Movies</option>
                                <option value="Malayalam">Malayalam Movies</option>
                                <option value="Kannada">Kannada Movies</option>
                            </select>
                        </div>
                        <button type="button" id="generate-movie-link-btn" class="button" style="height:42px; background:#f0f9ff; border:1px solid #bfdbfe; border-radius:8px; color:#1d4ed8; font-size:13px; font-weight:600; display:flex; align-items:center; justify-content:center; gap:6px; cursor:pointer; transition:all 0.2s; box-shadow:none; width:100%;">
                            <span class="dashicons dashicons-plus-alt2" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Generate & Add Link
                        </button>
                    </div>
                </div>

                <!-- Separator Line -->
                <div style="border-top:1px dashed #cbd5e1; padding-top:20px; margin-top:20px; margin-bottom:20px;">
                    <p style="margin:0 0 12px 0; font-size:13px; color:#475569; font-family:inherit;">Paste your movie stream URLs below, one per line. We'll handle the metadata.</p>
                    <textarea id="movie-links-input" placeholder="Example:
https://server.com/Avatar.2009.1080p.mp4
Inception.2010.720p.mkv" style="min-height:120px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:12px; font-size:13px; font-family:inherit; color:#1e293b; width:100%; box-sizing:border-box; line-height:1.6;"></textarea>
                </div>

                <div class="sunplex-actions" style="margin-top:20px;">
                    <button id="scan-movies-btn" class="button" style="background:#fb4c01; border:none; border-radius:8px; padding:12px 28px; height:auto; font-size:13px; font-weight:700; color:#ffffff; display:flex; align-items:center; gap:8px; cursor:pointer; box-shadow:0 4px 12px rgba(251, 76, 1, 0.2); transition:0.2s;">
                        <span class="dashicons dashicons-search" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Scan & Preview
                    </button>
                </div>
            </div>

            <!-- RIGHT: Direct TMDB Search (second) -->
            <div class="sunplex-card" style="padding:25px; border-radius:16px; border:1px solid #e2e8f0; background:#ffffff; box-shadow:0 4px 20px rgba(0,0,0,0.02); margin-bottom: 25px;">
                <h3 style="font-family:inherit; font-size:20px; font-weight:700; color:#0f172a; margin:0 0 20px 0; display:flex; align-items:center; gap:8px; border-bottom:1px solid #f1f5f9; padding-bottom:15px;">
                    <span class="dashicons dashicons-search" style="color:#fb4c01; font-size:22px; width:22px; height:22px;"></span> 
                    Direct TMDB Search
                </h3>
                <p style="margin: 0 0 15px 0; font-size: 13px; color: #475569; font-family:inherit;">Search for any movie on TMDB and import it directly into your library.</p>
                <div class="series-search-container" style="margin-bottom: 25px;">
                    <div class="series-search-input-wrapper" style="display:flex; gap:10px; align-items:center;">
                        <input type="text" id="movie-search-input" autocomplete="off" placeholder="Search TMDB for Movies (e.g. Avatar)..." style="font-size:13px; padding:10px 12px; height:46px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; font-family:inherit; color:#1e293b; flex:1; box-sizing:border-box;">
                        <button id="search-movie-btn" class="button" style="background:#fb4c01; border:none; border-radius:8px; padding:0 24px; height:46px; font-size:13px; font-weight:700; color:#ffffff; cursor:pointer; box-shadow:0 4px 12px rgba(251, 76, 1, 0.2); transition:0.2s; display:flex; align-items:center; gap:6px;">
                            <span class="dashicons dashicons-search" style="font-size:16px; width:16px; height:16px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Search TMDB
                        </button>
                    </div>
                </div>
                <div class="sunplex-empty-state" style="padding: 30px 15px; background: #f8fafc; border-radius: 12px; text-align: center; border: 1px dashed #cbd5e1;">
                    <span class="dashicons dashicons-info" style="font-size:32px; width:32px; height:32px; color:#fb4c01; margin-bottom:10px;"></span>
                    <p style="margin:0; font-size:13px; font-weight:600; color:#475569; font-family:inherit;">Search results will appear in the preview area below.</p>
                </div>
            </div>

        </div>

        <div id="movie-preview-area" class="sunplex-preview-wrapper" style="display:none;">
            <!-- Previews will appear here via AJAX -->
        </div>
    </div>

    <div class="sunplex-tab-content" id="tab-series">
        <style>
            #tab-series > .sunplex-card {
                display: grid !important;
                grid-template-columns: 1fr 1fr !important;
                gap: 24px !important;
                align-items: stretch !important; /* Force equal height for items in the same row */
                padding: 0 !important;
                border: none !important;
                background: transparent !important;
                box-shadow: none !important;
            }
            #tab-series .wizard-step {
                display: flex !important;
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 15px !important;
                height: 100% !important;
                box-sizing: border-box !important;
                padding: 26px !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 12px !important;
                background: #ffffff !important;
                box-shadow: 0 4px 20px rgba(0,0,0,0.02) !important;
                transition: all 0.3s ease !important;
                margin: 0 !important;
                position: relative !important;
            }
            #tab-series .wizard-step.active {
                border-color: #fb4c01 !important;
                box-shadow: 0 10px 25px rgba(251, 76, 1, 0.08) !important;
            }
            #tab-series .wizard-step::before {
                display: none !important; /* Hide old left colored borders or active markers */
            }
            #tab-series .step-number {
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                margin: 0 !important;
                width: 36px !important;
                height: 36px !important;
                border-radius: 8px !important;
                flex-shrink: 0 !important;
                background: #fff0e9 !important;
                color: #fb4c01 !important;
                box-shadow: inset 0 0 0 1px rgba(255, 75, 18, 0.12) !important;
            }
            #tab-series .step-content {
                width: 100% !important;
                height: 100% !important;
                display: flex !important;
                flex-direction: column !important;
                margin: 0 !important;
                padding: 0 !important;
                flex-grow: 1 !important;
            }
            #tab-series .step-content h3 {
                display: flex !important;
                align-items: center !important;
                gap: 12px !important;
                font-family: inherit !important;
                font-size: 19px !important;
                font-weight: 700 !important;
                color: #0f172a !important;
                border-bottom: 1px solid #f1f5f9 !important;
                padding-bottom: 14px !important;
                margin: 0 0 18px 0 !important;
                min-height: auto !important;
                background: transparent !important;
                text-shadow: none !important;
            }
            #tab-series .step-content .description {
                margin: 0 0 10px 0 !important;
                min-height: 0 !important;
                color: #64748b !important;
                font-size: 13px !important;
                line-height: 1.5 !important;
            }
            #tab-series .wizard-step:nth-of-type(1) {
                grid-column: 1 !important;
                grid-row: 1 !important;
            }
            #tab-series #step-2-links {
                grid-column: 2 !important;
                grid-row: 1 !important;
            }
            #tab-series #step-3-selection {
                grid-column: 1 !important;
                grid-row: 2 !important;
            }
            #tab-series #step-4-actions {
                grid-column: 2 !important;
                grid-row: 2 !important;
            }

            /* High-End TMDB Selection Preview Banner */
            #tab-series .series-selection-panel > .series-preview-mini {
                display: flex !important;
                align-items: center !important;
                gap: 24px !important;
                padding: 20px !important;
                border-radius: 16px !important;
                margin: 15px 0 0 0 !important;
                background: #ffffff !important;
                border: 1px solid #cbd5e1 !important;
                box-shadow: 0 10px 30px rgba(15, 23, 42, 0.03) !important;
                transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1) !important;
                position: relative !important;
                overflow: hidden !important;
            }

            /* In Library Green Glow Accent */
            #tab-series .series-selection-panel > .series-preview-mini.status-in-library {
                border-color: #bbf7d0 !important;
                background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%) !important;
                box-shadow: 0 10px 30px rgba(22, 163, 74, 0.03) !important;
            }
            
            /* New Series Blue Accent */
            #tab-series .series-selection-panel > .series-preview-mini.status-new {
                border-color: #bfdbfe !important;
                background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%) !important;
                box-shadow: 0 10px 30px rgba(59, 130, 246, 0.03) !important;
            }

            /* Hover animation */
            #tab-series .series-selection-panel > .series-preview-mini:hover {
                transform: translateY(-2px) !important;
                box-shadow: 0 12px 35px rgba(15, 23, 42, 0.06) !important;
            }

            /* Poster Wrapper with elegant border-radius and shadow */
            #tab-series .series-preview-mini .poster-wrapper {
                position: relative !important;
                width: 80px !important;
                height: 120px !important;
                flex-shrink: 0 !important;
                border-radius: 12px !important;
                overflow: hidden !important;
                box-shadow: 0 8px 16px rgba(15, 23, 42, 0.12) !important;
            }

            #tab-series .series-preview-mini .poster-wrapper img {
                width: 100% !important;
                height: 100% !important;
                object-fit: cover !important;
                display: block !important;
                transition: transform 0.5s ease !important;
            }

            #tab-series .series-preview-mini:hover .poster-wrapper img {
                transform: scale(1.05) !important;
            }

            #tab-series .series-preview-mini .poster-overlay {
                position: absolute !important;
                inset: 0 !important;
                background: linear-gradient(180deg, rgba(15, 23, 42, 0) 0%, rgba(15, 23, 42, 0.15) 100%) !important;
                pointer-events: none !important;
            }

            /* Details container */
            #tab-series .series-preview-mini .preview-details {
                display: flex !important;
                flex-direction: column !important;
                gap: 12px !important;
                flex-grow: 1 !important;
            }

            /* Modern Title Styling */
            #tab-series .series-preview-mini .preview-details h3 {
                font-family: inherit !important;
                font-size: 22px !important;
                font-weight: 800 !important;
                color: #0f172a !important;
                margin: 0 !important;
                padding: 0 !important;
                border-bottom: 0 !important;
                text-shadow: none !important;
            }

            /* Stats Grid Layout */
            #tab-series #series-local-status {
                display: grid !important;
                grid-template-columns: repeat(3, 1fr) !important;
                gap: 14px !important;
                margin-top: 5px !important;
                width: 100% !important;
            }

            /* Modern Stat Box Card styling */
            #tab-series .status-stat {
                display: flex !important;
                flex-direction: column !important;
                align-items: center !important; /* Centered horizontally */
                justify-content: center !important; /* Centered vertically */
                text-align: center !important;
                padding: 12px 14px !important;
                background: #ffffff !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 10px !important;
                transition: all 0.3s ease !important;
                box-shadow: 0 2px 4px rgba(15, 23, 42, 0.01) !important;
            }

            #tab-series .status-stat:hover {
                border-color: #94a3b8 !important;
                transform: translateY(-1px) !important;
                box-shadow: 0 4px 8px rgba(15, 23, 42, 0.02) !important;
            }

            /* Stat Header */
            #tab-series .status-stat .stat-header {
                display: flex !important;
                align-items: center !important;
                justify-content: center !important; /* Centered icon and text label */
                gap: 8px !important;
                margin-bottom: 8px !important;
                width: 100% !important;
            }

            /* Stat Icon */
            #tab-series .status-stat .stat-header span.dashicons {
                font-size: 15px !important;
                width: 15px !important;
                height: 15px !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
            }

            #tab-series .status-stat .stat-header span.icon-local {
                color: #64748b !important;
            }

            #tab-series .status-stat .stat-header span.icon-linked {
                color: #16a34a !important;
            }

            #tab-series .status-stat .stat-header span.icon-status {
                color: #3b82f6 !important;
            }

            /* Stat Label style */
            #tab-series .status-stat label {
                color: #64748b !important;
                font-family: inherit !important;
                font-size: 10px !important;
                font-weight: 700 !important;
                text-transform: uppercase !important;
                letter-spacing: 0.5px !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            /* Stat Value style */
            #tab-series .status-stat .stat-value {
                font-family: inherit !important;
                font-size: 18px !important;
                font-weight: 800 !important;
                color: #1e293b !important;
                line-height: 1 !important;
                text-align: center !important;
                width: 100% !important;
            }

            /* Specific text color for Linked value */
            #tab-series .status-stat.linked .stat-value {
                color: #16a34a !important;
            }

            /* Status Badge specific card backgrounds */
            #tab-series .status-badge.in-db {
                background: #f0fdf4 !important;
                border-color: #bbf7d0 !important;
            }
            
            #tab-series .status-badge.in-db .stat-value {
                color: #15803d !important;
            }
            
            #tab-series .status-badge.is-new {
                background: #eff6ff !important;
                border-color: #bfdbfe !important;
            }

            #tab-series .status-badge.is-new .stat-value {
                color: #1d4ed8 !important;
            }
        </style>
        <div class="sunplex-card">
            <!-- Step 1: Identify Series -->
            <div class="wizard-step">
                <div class="step-content">
                    <h3>
                        <span class="step-number" style="background:#fff0e9; color:#fb4c01; box-shadow: inset 0 0 0 1px rgba(255, 75, 18, 0.12);"><span class="dashicons dashicons-search"></span></span>
                        Step 1: Identify Series
                    </h3>
                    <p class="description">Type the series name to find it on TMDB. If it's already in your library, we'll show its status.</p>
                    <div class="series-search-container">
                        <div class="series-search-input-wrapper">
                            <span class="dashicons dashicons-search search-icon"></span>
                            <input type="text" id="series-search-input" autocomplete="off" placeholder="Example: Game of Thrones...">
                            <button id="search-series-btn" class="button button-primary">Find Series</button>
                        </div>
                    </div>
                    <div id="series-select-preview" class="series-selection-panel" style="margin-top: 15px;"></div>
                </div>
            </div>

            <!-- Step 2: Link Episodes -->
            <div class="wizard-step" id="step-2-links" style="opacity:0.5; pointer-events:none;">
                <div class="step-content">
                    <h3>
                        <span class="step-number" style="background:#f0fdf4; color:#16a34a; box-shadow: inset 0 0 0 1px rgba(22, 163, 74, 0.12);"><span class="dashicons dashicons-admin-links"></span></span>
                        Step 2: Link Episodes
                    </h3>
                    
                    <!-- TV Series Quick Link Generator Tool (Now at the Top) -->
                    <div class="series-link-generator-tool" style="margin-top:5px; margin-bottom:15px;">
                        <p style="margin:0 0 10px 0; font-size:13px; font-weight:700; color:#fb4c01; display:flex; align-items:center; gap:6px; font-family:inherit;">
                            <span class="dashicons dashicons-redo" style="transform:rotate(90deg) scaleY(-1); font-size:15px; width:15px; height:15px;"></span> 
                            Quick Series Link Generator (From Details)
                        </p>
                        <div style="background:#ffffff; padding:12px; border-radius:10px; border:1px dashed #cbd5e1; display:flex; flex-direction:column; gap:10px;">
                            <div style="display:grid; grid-template-columns: 2.3fr 1fr; gap:8px;">
                                <input type="text" id="gen-series-name" placeholder="Series Name (e.g. Game of Thrones)" style="font-size:12px; padding:8px 10px; height:36px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; font-family:inherit; color:#1e293b; box-sizing:border-box;">
                                <input type="number" id="gen-series-season" placeholder="Season (1)" style="font-size:12px; padding:8px 10px; height:36px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; font-family:inherit; color:#1e293b; box-sizing:border-box;">
                            </div>
                            <div style="display:grid; grid-template-columns: 1fr 1fr 1.2fr 1.2fr; gap:8px;">
                                <input type="number" id="gen-series-start" placeholder="Start Ep (1)" style="font-size:12px; padding:8px 10px; height:36px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; font-family:inherit; color:#1e293b; box-sizing:border-box;">
                                <input type="number" id="gen-series-end" placeholder="End Ep (10)" style="font-size:12px; padding:8px 10px; height:36px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; font-family:inherit; color:#1e293b; box-sizing:border-box;">
                                <select id="gen-series-lang" style="font-size:12px; height:36px; padding:6px 10px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                    <option value="English">English</option>
                                    <option value="Hindi">Hindi</option>
                                    <option value="Bangla">Bangla</option>
                                    <option value="South.Indian">South Indian</option>
                                    <option value="Foreign">Foreign</option>
                                    <option value="Others">Others</option>
                                </select>
                                <select id="gen-series-audio" style="font-size:12px; height:36px; padding:6px 10px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                    <option value="single">Single Audio</option>
                                    <option value="dual">Dual Audio</option>
                                    <option value="hindub">Hindi Dubbed</option>
                                </select>
                            </div>
                            <div id="gen-series-foreign-wrapper" style="display:none; width:100%;">
                                <select id="gen-series-foreign-lang" style="width:100%; font-size:12px; height:36px; padding:6px 10px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                    <option value="African">African Movies</option>
                                    <option value="Arabic">Arabic Movies</option>
                                    <option value="Argentina">Argentina Movies</option>
                                    <option value="Belgium">Belgium Movies</option>
                                    <option value="Brazilian">Brazilian Movies</option>
                                    <option value="Canada">Canada Movies</option>
                                    <option value="Chinese">Chinese Movies</option>
                                    <option value="Denmark">Denmark Movies</option>
                                    <option value="Egyptian">Egyptian Movies</option>
                                    <option value="Filipino">Filipino Movies</option>
                                    <option value="Finnish">Finnish Movies</option>
                                    <option value="French">French Movies</option>
                                    <option value="German">German Movies</option>
                                    <option value="Iceland">Iceland Movies</option>
                                    <option value="Indonesian">Indonesian Movies</option>
                                    <option value="Irani">Irani Movies</option>
                                    <option value="Ireland">Ireland Movies</option>
                                    <option value="Italian">Italian Movies</option>
                                    <option value="Japanese">Japanese Movies</option>
                                    <option value="Kazakh">Kazakh Movies</option>
                                    <option value="Korean">Korean Movies</option>
                                    <option value="Latvian">Latvian Movies</option>
                                    <option value="Malaysian">Malaysian Movies</option>
                                    <option value="Mexican">Mexican Movies</option>
                                    <option value="Netherlands">Netherlands Movies</option>
                                    <option value="Norwegian">Norwegian Movies</option>
                                    <option value="Pakistani">Pakistani Movies</option>
                                    <option value="Polish">Polish Movies</option>
                                    <option value="Portuguese">Portuguese Movies</option>
                                    <option value="Punjabi">Punjabi Movies</option>
                                    <option value="Russian">Russian Movies</option>
                                    <option value="Spanish">Spanish Movies</option>
                                    <option value="Sweden">Sweden Movies</option>
                                    <option value="Thailand">Thailand Movies</option>
                                    <option value="Turkish">Turkish Movies</option>
                                    <option value="Ukraine">Ukraine Movies</option>
                                    <option value="Uruguayan">Uruguayan Movies</option>
                                    <option value="Vietnamese">Vietnamese Movies</option>
                                </select>
                            </div>
                            <div id="gen-series-south-indian-wrapper" style="display:none; width:100%;">
                                <select id="gen-series-south-indian-lang" style="width:100%; font-size:12px; height:36px; padding:6px 10px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-family:inherit; color:#1e293b; box-sizing:border-box; cursor:pointer;">
                                    <option value="Tamil">Tamil Movies</option>
                                    <option value="Telugu">Telugu Movies</option>
                                    <option value="Malayalam">Malayalam Movies</option>
                                    <option value="Kannada">Kannada Movies</option>
                                </select>
                            </div>
                            <button type="button" id="generate-series-link-btn" class="button" style="height:38px; background:#f0f9ff; border:1px solid #bfdbfe; border-radius:8px; color:#1d4ed8; font-size:12px; font-weight:600; display:flex; align-items:center; justify-content:center; gap:6px; cursor:pointer; transition:all 0.2s; box-shadow:none; width:100%;">
                                <span class="dashicons dashicons-plus-alt2" style="font-size:15px; width:15px; height:15px; display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Generate & Add Series Links
                            </button>
                        </div>
                    </div>

                    <!-- Link Generator Tool (From Base URL) (Second) -->
                    <div class="link-generator-tool" style="margin-bottom:15px;">
                        <p style="margin:0 0 6px 0; font-size:12px; font-weight:700; color:#3b82f6; display:flex; align-items:center; gap:4px;">
                            <span class="dashicons dashicons-hammer" style="font-size:13px; width:13px; height:13px;"></span> Quick Link Generator (From Base URL)
                        </p>
                        <div style="display:flex; gap:8px; align-items:center; background:#ffffff; padding:10px; border-radius:10px; border:1px dashed #cbd5e1;">
                            <input type="number" id="gen-start-ep" placeholder="Start" style="width:70px; height:34px; font-size:12px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; padding:6px 8px; box-sizing:border-box;">
                            <span style="font-size:12px; color:#64748b;">to</span>
                            <input type="number" id="gen-end-ep" placeholder="End" style="width:70px; height:34px; font-size:12px; border:1px solid #cbd5e1; border-radius:8px; background:#f8fafc; padding:6px 8px; box-sizing:border-box;">
                            <button id="generate-seq-links-btn" class="button" style="height:34px; background:#f3f4f6; border:1px solid #d1d5db; border-radius:8px; color:#374151; font-size:11px; font-weight:600; cursor:pointer; padding:0 12px;">Generate</button>
                        </div>
                    </div>

                    <!-- Separator Line & Textarea (Bottom) -->
                    <div style="border-top:1px dashed #cbd5e1; padding-top:15px; margin-top:10px;">
                        <p class="description" style="margin:0 0 10px 0; font-size:12px; color:#475569; font-family:inherit;">Copy and paste your episode URLs here. Each link on a new line.</p>
                        <textarea id="series-links-input" placeholder="Example:
https://server.com/S01E01.mp4
https://server.com/S01E02.mp4" style="min-height:100px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:10px; font-size:12px; font-family:inherit; color:#1e293b; width:100%; box-sizing:border-box; line-height:1.5;"></textarea>
                    </div>
                </div>
            </div>

            <!-- Step 3: Select Season & Episodes -->
            <div class="wizard-step" id="step-3-selection" style="opacity:0.5; pointer-events:none;">
                <div class="step-content">
                    <h3>
                        <span class="step-number" style="background:#fff7ed; color:#ea580c; box-shadow: inset 0 0 0 1px rgba(234, 88, 12, 0.12);"><span class="dashicons dashicons-list-view"></span></span>
                        Step 3: Select Season & Episodes
                    </h3>
                    
                    <div class="season-selector-wrapper" style="margin-bottom:15px; display:flex; align-items:center; gap:10px;">
                        <label style="font-size:13px; font-weight:700; color:#334155; font-family:inherit;">Select Season:</label>
                        <select id="select-season-dropdown" style="width:220px; height:40px; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-size:13px; font-family:inherit; cursor:pointer;">
                            <option value="">-- Choose Season --</option>
                        </select>
                    </div>

                    <!-- Episode Selector Grid with Scrollbar, Check All option, and Proceed Button -->
                    <div id="season-episodes-list-container" style="display:none; background:#f8fafc; border:1px solid #cbd5e1; border-radius:12px; padding:20px; margin-top:15px; flex-grow:1; display:flex; flex-direction:column;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px; border-bottom:1px solid #cbd5e1; padding-bottom:10px;">
                            <span style="font-size:14px; font-weight:700; color:#0f172a; font-family:inherit;" id="selected-season-title">Episodes</span>
                            <label style="display:flex; align-items:center; gap:6px; font-size:13px; font-weight:700; color:#fb4c01; cursor:pointer; user-select:none;">
                                <input type="checkbox" id="check-all-episodes" style="border:1px solid #cbd5e1; border-radius:4px; width:16px; height:16px;"> Check All
                            </label>
                        </div>
                        <div id="season-episodes-grid" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap:12px; max-height:220px; overflow-y:auto; padding:5px; flex-grow:1;">
                            <!-- Dynamically loaded by JS -->
                        </div>
                        <div style="margin-top:auto; display:flex; justify-content:flex-end; border-top:1px solid #e2e8f0; padding-top:15px;">
                             <button type="button" id="proceed-to-step-4-btn" class="button button-primary button-hero" style="background:#fb4c01 !important; border-color:#fb4c01 !important; box-shadow:0 4px 12px rgba(251, 76, 1, 0.25) !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; gap: 8px !important;">
                                 <span class="dashicons dashicons-arrow-right-alt2" style="margin: 0 !important; font-size: 20px !important; width: 20px !important; height: 20px !important; display: inline-flex !important; align-items: center !important; justify-content: center !important;"></span> Proceed to Deployment (Step 4)
                             </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 4: Deployment -->
            <div class="wizard-step" id="step-4-actions" style="opacity:0.5; pointer-events:none;">
                <div class="step-content">
                    <h3>
                        <span class="step-number" style="background:#fff0e9; color:#fb4c01; box-shadow: inset 0 0 0 1px rgba(255, 75, 18, 0.12);"><span class="dashicons dashicons-controls-play"></span></span>
                        Step 4: Deployment
                    </h3>
                    <p class="description">Deploy the checked episodes into your library using bulk matching or fast metadata sync.</p>

                    <!-- Selected Episodes Preview Area (Step 4) -->
                    <div id="selected-episodes-preview-step4" style="display:none; margin-bottom:20px; background:#f0fdf4; border:1px solid #bbf7d0; padding:15px; border-radius:10px;">
                        <p style="margin:0 0 10px 0; font-size:13px; font-weight:700; color:#16a34a; display:flex; align-items:center; gap:6px;">
                            <span class="dashicons dashicons-yes-alt" style="display:inline-flex; align-items:center; justify-content:center; line-height:1; margin:0;"></span> Checked & Ready for Deployment: <span id="selected-episodes-count-badge" style="background:#16a34a; color:white; padding:2px 8px; border-radius:20px; font-size:11px; font-weight:700; margin-left:5px;">0</span>
                        </p>
                        <div id="selected-episodes-list-badge-container" style="display:flex; flex-wrap:wrap; gap:6px; max-height:100px; overflow-y:auto; padding:2px;">
                            <!-- Badges will be generated dynamically -->
                        </div>
                    </div>

                    <div style="margin: 0 0 15px 0; display: flex; gap: 10px;">
                        <label class="featured-label" style="display:inline-flex; align-items:center; gap:8px; font-size:12px; color:#334155; cursor:pointer; padding:9px 12px; border:1px solid #cbd5e1; border-radius:8px; background:#ffffff; font-weight:700;">
                            <input type="checkbox" id="series-featured-checkbox" style="border:1px solid #cbd5e1; margin:0; cursor:pointer;"> Mark as Featured Title
                        </label>
                        <label class="app-only-label" style="display:inline-flex; align-items:center; gap:8px; font-size:12px; color:#d01c1c; cursor:pointer; padding:9px 12px; border:1px solid #fca5a5; border-radius:8px; background:#fff5f5; font-weight:700;">
                            <input type="checkbox" id="series-app-only-checkbox" style="border:1px solid #cbd5e1; margin:0; cursor:pointer;"> Available only in the App (App Only)
                        </label>
                    </div>

                    <div class="sunplex-actions" style="justify-content: flex-start; gap:15px; margin-top: auto;">
                        <button type="button" id="scan-series-btn" class="button button-primary button-hero" style="background:#fb4c01 !important; border-color:#fb4c01 !important; box-shadow:0 4px 12px rgba(251, 76, 1, 0.25) !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; gap: 8px !important;">
                            <span class="dashicons dashicons-media-video" style="margin: 0 !important; font-size: 20px !important; width: 20px !important; height: 20px !important; display: inline-flex !important; align-items: center !important; justify-content: center !important;"></span> Match & Import Video Links
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>




    <!-- Progress Modal -->
    <div id="sunplex-progress-modal" class="sunplex-modal">
        <div class="sunplex-modal-content">
            <h3>Importing Data...</h3>
            <div class="progress-container" style="background:#f1f5f9; height:12px; border-radius:6px; overflow:hidden; margin:20px 0;">
                <div id="progress-bar" class="progress-bar" style="background:#fb4c01; height:100%; width:0%; transition:width 0.3s;"></div>
            </div>
            <p id="progress-status">Preparing...</p>
            <div id="progress-results" style="margin-top:15px; max-height:200px; overflow-y:auto; border-top:1px solid #e2e8f0; display:none; padding-top:10px;"></div>
            <div id="progress-actions" style="margin-top:20px; display:none; text-align:right;">
                <button type="button" class="button button-secondary" onclick="jQuery('#sunplex-progress-modal').fadeOut()">Close Window</button>
            </div>
        </div>
    </div>
</div>
