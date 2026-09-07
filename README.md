# SunPlex Studio - Auto Importer & Premium Sliders

[![WordPress Plugin](https://img.shields.io/badge/WordPress-Plugin-blue.svg)](https://wordpress.org)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D%207.4-8892BF.svg)](https://php.net)
[![License](https://img.shields.io/badge/License-GPLv2-orange.svg)](LICENSE)

**SunPlex Studio** is a feature-rich WordPress plugin designed for automated content importing, high-performance responsive sliders, and live search integrations for entertainment and media websites running DooPlay or compatible themes.

---

## 🚀 Key Features

* **⚡ Automated Content Importer**: Automatically fetch and import data for Movies, TV Shows, Games, Softwares, and Tutorials with rich metadata, taxonomies, and poster imagery.
* **🎞️ Premium Sliders & Carousels**: Highly optimized responsive carousel components for trending content, top-rated titles, and custom collections.
* **🔍 Live REST API Search**: Ultra-fast live search functionality with cached queries for immediate results and minimum server overhead.
* **📊 Admin Control Panel**: Intuitive WordPress dashboard UI to manage auto-importer options, slider settings, and system diagnostics.
* **⚡ Intelligent Caching & Performance**: Built-in object cache wrappers and transient management to ensure fast loading times even under heavy traffic.
* **📱 Responsive & Touch-Friendly**: Built with modern JavaScript and optimized CSS for flawless mobile and desktop experience.

---

## 🛠️ Supported Post Types

- 🎬 **Movies** (`movies`)
- 📺 **TV Shows** (`tvshows`)
- 🎮 **Games** (`games`)
- 💻 **Softwares** (`softwares`)
- 📚 **Tutorials** (`tutorials`)

---

## 📋 Requirements

* WordPress 5.8 or higher
* PHP 7.4 or higher (PHP 8.x recommended)
* MySQL 5.7+ or MariaDB 10.2+
* Compatible WordPress Theme (e.g., DooPlay or SunPlex Theme)

---

## 📂 Project Structure

```text
SunPlex-Smart-Slider/
├── admin-dashboard.php        # Admin control panel interface and options
├── sunplex-premium-sliders.php# Core plugin entry point, hooks & caching logic
├── assets/                    # Frontend/Backend CSS, JavaScript, and asset files
│   ├── custom.scripts.js
│   ├── importer-script.js
│   ├── importer-style.css
│   ├── style.css
│   └── js/
├── includes/                  # Core functionality modules
│   ├── admin-page.php
│   ├── importer-logic.php    # Auto-post importing engine
│   ├── sp-log.php             # Logging utilities
│   └── sp-rest-api.php        # REST API endpoints
└── templates/                 # Video player & slider template views
    ├── jwplayer.php
    └── sections/
```

---

## 🔧 Installation

1. Download or clone this repository:
   ```bash
   git clone https://github.com/rayhanvision-a11y/Dooplay-theme-auto-post.git
   ```
2. Upload the `SunPlex-Smart-Slider` folder to your WordPress plugins directory (`wp-content/plugins/`).
3. Log in to your WordPress Admin Dashboard.
4. Go to **Plugins > Installed Plugins** and click **Activate** under **SunPlex Studio**.
5. Configure settings under the **SunPlex Studio** admin menu.

---

## 📜 License

This plugin is licensed under the GPL v2 or later.

---

## 👨‍💻 Author & Support

- **Author**: SunPlex Developer / Rayhan Vision
- **GitHub**: [@rayhanvision-a11y](https://github.com/rayhanvision-a11y)
