/**
 * Humas API Core - Admin JavaScript
 */

const App = {
    // ========================
    // INITIALIZATION
    // ========================
    init() {
        this.bindMobileMenu();
        this.bindAlertDismiss();
        this.bindFormValidation();
        this.bindAjaxForms();
        this.bindDeleteConfirm();
        this.bindCopyButtons();
        this.bindCollapsible();
        console.log('Humas API Core initialized');
    },

    // ========================
    // MOBILE MENU
    // ========================
    bindMobileMenu() {
        const toggle = document.querySelector('.menu-toggle');
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.createElement('div');
        overlay.className = 'sidebar-overlay';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99;display:none;';
        document.body.appendChild(overlay);

        if (toggle && sidebar) {
            toggle.addEventListener('click', () => {
                sidebar.classList.toggle('open');
                overlay.style.display = sidebar.classList.contains('open') ? 'block' : 'none';
            });
            overlay.addEventListener('click', () => {
                sidebar.classList.remove('open');
                overlay.style.display = 'none';
            });
        }
    },

    // ========================
    // ALERT DISMISS
    // ========================
    bindAlertDismiss() {
        document.querySelectorAll('.alert .alert-close').forEach(btn => {
            btn.addEventListener('click', () => {
                btn.closest('.alert').remove();
            });
        });

        // Auto-dismiss alerts after 5 seconds
        document.querySelectorAll('.alert[data-auto-dismiss]').forEach(alert => {
            setTimeout(() => {
                if (alert.parentNode) {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    alert.style.transition = 'all .3s ease';
                    setTimeout(() => alert.remove(), 300);
                }
            }, 5000);
        });
    },

    // ========================
    // FORM VALIDATION
    // ========================
    bindFormValidation() {
        document.querySelectorAll('form[data-validate]').forEach(form => {
            form.addEventListener('submit', (e) => {
                if (!this.validateForm(form)) {
                    e.preventDefault();
                }
            });
        });
    },

    validateForm(form) {
        let isValid = true;
        form.querySelectorAll('.form-control[required]').forEach(input => {
            if (!input.value.trim()) {
                this.showFieldError(input, 'Field ini wajib diisi');
                isValid = false;
            } else {
                this.clearFieldError(input);
            }
        });

        // Email validation
        form.querySelectorAll('.form-control[type="email"]').forEach(input => {
            if (input.value && !this.isValidEmail(input.value)) {
                this.showFieldError(input, 'Format email tidak valid');
                isValid = false;
            }
        });

        // Password strength
        form.querySelectorAll('.form-control[data-min-length]').forEach(input => {
            const minLen = parseInt(input.dataset.minLength);
            if (input.value && input.value.length < minLen) {
                this.showFieldError(input, `Minimal ${minLen} karakter`);
                isValid = false;
            }
        });

        return isValid;
    },

    showFieldError(input, message) {
        input.classList.add('is-invalid');
        let feedback = input.parentNode.querySelector('.invalid-feedback');
        if (!feedback) {
            feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            input.parentNode.appendChild(feedback);
        }
        feedback.textContent = message;
    },

    clearFieldError(input) {
        input.classList.remove('is-invalid');
        const feedback = input.parentNode.querySelector('.invalid-feedback');
        if (feedback) feedback.remove();
    },

    isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    },

    // ========================
    // AJAX FORMS
    // ========================
    bindAjaxForms() {
        document.querySelectorAll('form[data-ajax]').forEach(form => {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = form.querySelector('[type="submit"]');
                const originalText = btn.innerHTML;

                btn.disabled = true;
                btn.innerHTML = '<span class="spinner"></span> Memproses...';

                try {
                    const formData = new FormData(form);
                    const response = await fetch(form.action, {
                        method: form.method || 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });

                    const data = await response.json();

                    if (data.success) {
                        this.showToast(data.message || 'Berhasil!', 'success');
                        if (form.dataset.redirect) {
                            setTimeout(() => window.location.href = form.dataset.redirect, 1000);
                        } else if (form.dataset.reload) {
                            setTimeout(() => window.location.reload(), 1000);
                        }
                    } else {
                        this.showToast(data.message || 'Terjadi kesalahan.', 'danger');
                    }
                } catch (err) {
                    this.showToast('Koneksi gagal. Coba lagi.', 'danger');
                } finally {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            });
        });
    },

    // ========================
    // DELETE CONFIRMATION
    // ========================
    bindDeleteConfirm() {
        document.querySelectorAll('[data-confirm-delete]').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const message = btn.dataset.confirmDelete || 'Apakah Anda yakin ingin menghapus data ini?';
                if (!confirm(message)) {
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }
            });
        });
    },

    // ========================
    // COPY BUTTONS
    // ========================
    bindCopyButtons() {
        document.querySelectorAll('[data-copy]').forEach(btn => {
            btn.addEventListener('click', () => {
                const target = document.querySelector(btn.dataset.copy);
                if (target) {
                    navigator.clipboard.writeText(target.textContent.trim()).then(() => {
                        this.showToast('Berhasil disalin ke clipboard!', 'success');
                        btn.innerHTML = '&#10003;';
                        setTimeout(() => btn.innerHTML = 'Salin', 2000);
                    }).catch(() => {
                        // Fallback
                        const textarea = document.createElement('textarea');
                        textarea.value = target.textContent.trim();
                        document.body.appendChild(textarea);
                        textarea.select();
                        document.execCommand('copy');
                        document.body.removeChild(textarea);
                        this.showToast('Berhasil disalin!', 'success');
                    });
                }
            });
        });
    },

    // ========================
    // COLLAPSIBLE SECTIONS
    // ========================
    bindCollapsible() {
        document.querySelectorAll('.form-section-header').forEach(header => {
            header.addEventListener('click', () => {
                const body = header.nextElementSibling;
                const icon = header.querySelector('.collapse-icon');
                if (body) {
                    body.style.display = body.style.display === 'none' ? '' : 'none';
                    if (icon) icon.textContent = body.style.display === 'none' ? '+' : '-';
                }
            });
        });
    },

    // ========================
    // TOAST NOTIFICATIONS
    // ========================
    showToast(message, type = 'info') {
        const container = document.getElementById('toast-container') || this.createToastContainer();
        const toast = document.createElement('div');
        toast.className = `alert alert-${type}`;
        toast.setAttribute('data-auto-dismiss', 'true');
        toast.innerHTML = `<span class="alert-icon">${this.getAlertIcon(type)}</span><span>${this.escapeHtml(message)}</span>`;
        container.appendChild(toast);

        // Auto remove
        setTimeout(() => {
            if (toast.parentNode) {
                toast.style.opacity = '0';
                toast.style.transform = 'translateX(100%)';
                toast.style.transition = 'all .3s ease';
                setTimeout(() => toast.remove(), 300);
            }
        }, 5000);
    },

    createToastContainer() {
        const container = document.createElement('div');
        container.id = 'toast-container';
        container.style.cssText = 'position:fixed;top:1rem;right:1rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem;max-width:400px;';
        document.body.appendChild(container);
        return container;
    },

    getAlertIcon(type) {
        const icons = {
            success: '&#10003;',
            danger: '&#10007;',
            warning: '&#9888;',
            info: '&#8505;'
        };
        return icons[type] || icons.info;
    },

    // ========================
    // MODAL
    // ========================
    openModal(id) {
        const modal = document.getElementById(id);
        if (modal) modal.style.display = 'flex';
    },

    closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) modal.style.display = 'none';
    },

    // ========================
    // TABLE BUILDER (Dynamic Fields)
    // ========================
    fieldCount: 0,

    addField(containerId) {
        this.fieldCount++;
        const container = document.getElementById(containerId);
        if (!container) return;

        const fieldHtml = `
        <div class="field-card" id="field-${this.fieldCount}">
            <div class="field-card-header">
                <div class="d-flex items-center gap-1">
                    <span class="field-card-number">${this.fieldCount}</span>
                    <strong>Kolom #${this.fieldCount}</strong>
                </div>
                <div class="field-card-actions">
                    <button type="button" class="btn btn-ghost btn-sm" onclick="App.toggleFieldDetail(${this.fieldCount})" data-tooltip="Detail">&#9660;</button>
                    <button type="button" class="btn btn-ghost btn-sm text-danger" onclick="App.removeField(${this.fieldCount})" data-tooltip="Hapus">&#10007;</button>
                </div>
            </div>
            <div class="field-card-body" id="field-body-${this.fieldCount}">
                <div class="field-grid">
                    <div class="form-group">
                        <label class="form-label">Nama Kolom <span class="required">*</span></label>
                        <input type="text" name="attributes[${this.fieldCount}][attribute_key]" class="form-control" required placeholder="contoh: nama_siswa" pattern="[a-zA-Z_][a-zA-Z0-9_]*" title="Gunakan huruf, angka, underscore. Diawali huruf/underscore.">
                        <span class="form-hint">Nama kolom di database</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tipe Data <span class="required">*</span></label>
                        <select name="attributes[${this.fieldCount}][column_type]" class="form-control" required onchange="App.onTypeChange(${this.fieldCount}, this.value)">
                            <option value="">Pilih Tipe...</option>
                            <option value="INT">INT (Bilangan Bulat)</option>
                            <option value="VARCHAR">VARCHAR (Teks Pendek)</option>
                            <option value="TEXT">TEXT (Teks Panjang)</option>
                            <option value="DECIMAL">DECIMAL (Desimal)</option>
                            <option value="DATE">DATE (Tanggal)</option>
                            <option value="DATETIME">DATETIME (Tanggal & Waktu)</option>
                            <option value="TIMESTAMP">TIMESTAMP (Timestamp)</option>
                            <option value="BOOLEAN">BOOLEAN (Ya/Tidak)</option>
                            <option value="ENUM">ENUM (Pilihan)</option>
                            <option value="BIGINT">BIGINT (Bilangan Besar)</option>
                        </select>
                    </div>
                    <div class="form-group" id="length-group-${this.fieldCount}">
                        <label class="form-label">Panjang</label>
                        <input type="number" name="attributes[${this.fieldCount}][column_length]" class="form-control" value="255" min="1" max="65535" placeholder="255">
                        <span class="form-hint">Panjang karakter (untuk VARCHAR/CHAR)</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Display Name</label>
                        <input type="text" name="attributes[${this.fieldCount}][display_name]" class="form-control" placeholder="Nama Siswa">
                        <span class="form-hint">Label yang ditampilkan di form</span>
                    </div>
                </div>
                <div class="field-grid mt-1">
                    <div class="form-group" id="enum-group-${this.fieldCount}" style="display:none">
                        <label class="form-label">Nilai ENUM <span class="required">*</span></label>
                        <input type="text" name="attributes[${this.fieldCount}][enum_values]" class="form-control" placeholder="aktif,nonaktif,pending">
                        <span class="form-hint">Pisahkan dengan koma</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Default Value</label>
                        <input type="text" name="attributes[${this.fieldCount}][default_value]" class="form-control" placeholder="(kosongkan jika null)">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Deskripsi</label>
                        <input type="text" name="attributes[${this.fieldCount}][description]" class="form-control" placeholder="Keterangan kolom">
                        <span class="form-hint">Akan menjadi COMMENT di database</span>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-1">
                    <label class="form-check">
                        <input type="checkbox" name="attributes[${this.fieldCount}][is_required]" value="1">
                        <label>NOT NULL</label>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="attributes[${this.fieldCount}][is_unique]" value="1">
                        <label>UNIQUE</label>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="attributes[${this.fieldCount}][is_unsigned]" value="1">
                        <label>UNSIGNED</label>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="attributes[${this.fieldCount}][is_primary]" value="1" onchange="App.onPrimaryChange(${this.fieldCount}, this.checked)">
                        <label>PRIMARY KEY</label>
                    </label>
                    <label class="form-check" id="auto-inc-group-${this.fieldCount}" style="display:none">
                        <input type="checkbox" name="attributes[${this.fieldCount}][auto_increment]" value="1">
                        <label>AUTO_INCREMENT</label>
                    </label>
                </div>
            </div>
        </div>`;

        container.insertAdjacentHTML('beforeend', fieldHtml);
        this.updateFieldNumbers();
    },

    removeField(id) {
        const field = document.getElementById(`field-${id}`);
        if (field) {
            field.remove();
            this.updateFieldNumbers();
        }
    },

    toggleFieldDetail(id) {
        const body = document.getElementById(`field-body-${id}`);
        if (body) {
            body.style.display = body.style.display === 'none' ? '' : 'none';
        }
    },

    onTypeChange(id, type) {
        const lengthGroup = document.getElementById(`length-group-${id}`);
        const enumGroup = document.getElementById(`enum-group-${id}`);

        if (lengthGroup) {
            lengthGroup.style.display = ['VARCHAR', 'CHAR', 'DECIMAL'].includes(type) ? '' : 'none';
            if (type === 'DECIMAL') {
                lengthGroup.querySelector('.form-hint').textContent = 'Format: panjang,desimal (contoh: 10,2)';
            }
        }
        if (enumGroup) {
            enumGroup.style.display = type === 'ENUM' ? '' : 'none';
        }
    },

    onPrimaryChange(id, checked) {
        const autoIncGroup = document.getElementById(`auto-inc-group-${id}`);
        if (autoIncGroup) {
            autoIncGroup.style.display = checked ? '' : 'none';
        }
    },

    updateFieldNumbers() {
        document.querySelectorAll('.field-card').forEach((card, index) => {
            const num = card.querySelector('.field-card-number');
            if (num) num.textContent = index + 1;
        });
    },

    // ========================
    // FOREIGN KEY BUILDER
    // ========================
    fkCount: 0,

    addForeignKey(containerId) {
        this.fkCount++;
        const container = document.getElementById(containerId);
        if (!container) return;

        const html = `
        <div class="field-card" id="fk-${this.fkCount}">
            <div class="field-card-header">
                <strong>Foreign Key #${this.fkCount}</strong>
                <button type="button" class="btn btn-ghost btn-sm text-danger" onclick="App.removeForeignKey(${this.fkCount})">&#10007;</button>
            </div>
            <div class="field-grid">
                <div class="form-group">
                    <label class="form-label">Kolom <span class="required">*</span></label>
                    <input type="text" name="foreign_keys[${this.fkCount}][column]" class="form-control" required placeholder="user_id">
                </div>
                <div class="form-group">
                    <label class="form-label">Tabel Referensi <span class="required">*</span></label>
                    <input type="text" name="foreign_keys[${this.fkCount}][reference_table]" class="form-control" required placeholder="users">
                </div>
                <div class="form-group">
                    <label class="form-label">Kolom Referensi <span class="required">*</span></label>
                    <input type="text" name="foreign_keys[${this.fkCount}][reference_column]" class="form-control" required placeholder="id" value="id">
                </div>
                <div class="form-group">
                    <label class="form-label">ON DELETE</label>
                    <select name="foreign_keys[${this.fkCount}][on_delete]" class="form-control">
                        <option value="RESTRICT">RESTRICT</option>
                        <option value="CASCADE">CASCADE</option>
                        <option value="SET NULL">SET NULL</option>
                        <option value="NO ACTION">NO ACTION</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">ON UPDATE</label>
                    <select name="foreign_keys[${this.fkCount}][on_update]" class="form-control">
                        <option value="RESTRICT">RESTRICT</option>
                        <option value="CASCADE">CASCADE</option>
                        <option value="SET NULL">SET NULL</option>
                        <option value="NO ACTION">NO ACTION</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Nama Constraint</label>
                    <input type="text" name="foreign_keys[${this.fkCount}][name]" class="form-control" placeholder="fk_tabel_kolom">
                    <span class="form-hint">Opsional, akan di-generate otomatis</span>
                </div>
            </div>
        </div>`;

        container.insertAdjacentHTML('beforeend', html);
    },

    removeForeignKey(id) {
        const el = document.getElementById(`fk-${id}`);
        if (el) el.remove();
    },

    // ========================
    // INDEX BUILDER
    // ========================
    idxCount: 0,

    addIndex(containerId) {
        this.idxCount++;
        const container = document.getElementById(containerId);
        if (!container) return;

        const html = `
        <div class="field-card" id="idx-${this.idxCount}">
            <div class="field-card-header">
                <strong>Index #${this.idxCount}</strong>
                <button type="button" class="btn btn-ghost btn-sm text-danger" onclick="App.removeIndex(${this.idxCount})">&#10007;</button>
            </div>
            <div class="field-grid">
                <div class="form-group">
                    <label class="form-label">Tipe Index</label>
                    <select name="indexes[${this.idxCount}][type]" class="form-control">
                        <option value="INDEX">INDEX (Normal)</option>
                        <option value="UNIQUE">UNIQUE</option>
                        <option value="FULLTEXT">FULLTEXT</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Kolom <span class="required">*</span></label>
                    <input type="text" name="indexes[${this.idxCount}][columns]" class="form-control" required placeholder="kolom1,kolom2">
                    <span class="form-hint">Pisahkan dengan koma untuk composite index</span>
                </div>
                <div class="form-group">
                    <label class="form-label">Nama Index</label>
                    <input type="text" name="indexes[${this.idxCount}][name]" class="form-control" placeholder="idx_kolom">
                    <span class="form-hint">Opsional, akan di-generate otomatis</span>
                </div>
            </div>
        </div>`;

        container.insertAdjacentHTML('beforeend', html);
    },

    removeIndex(id) {
        const el = document.getElementById(`idx-${id}`);
        if (el) el.remove();
    },

    // ========================
    // UTILITY
    // ========================
    escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    },

    // Toggle table options
    toggleTableOptions() {
        const ts = document.getElementById('timestamps-option');
        const sd = document.getElementById('soft-delete-option');
        // These are always visible now, but can be enhanced
    }
};

// Initialize on DOM ready
document.addEventListener('DOMContentLoaded', () => App.init());
