// Router Class
class Router {
    constructor() {
        this.currentPage = 'login';
        this.isAuthenticated = false;
    }

    navigate(page) {
        this.currentPage = page;
        this.render();
    }

    render() {
        // Hide all pages
        const allPages = document.querySelectorAll('.page');
        allPages.forEach(page => page.classList.add('hidden'));

        // Show the current page
        switch (this.currentPage) {
            case 'login':
                document.getElementById('loginPage')?.classList.remove('hidden');
                this.setupLoginHandlers();
                break;
            case 'register':
                document.getElementById('registerPage')?.classList.remove('hidden');
                this.setupRegisterHandlers();
                break;
            case 'dashboard':
                document.getElementById('dashboardPage')?.classList.remove('hidden');
                this.setupDashboardHandlers();
                this.updatePageContent('dashboard');
                break;
            default:
                document.getElementById('loginPage')?.classList.remove('hidden');
                this.setupLoginHandlers();
        }
    }

    setupLoginHandlers() {
        const loginForm = document.getElementById('loginForm');
        const goToRegister = document.getElementById('goToRegister');

        loginForm?.addEventListener('submit', (e) => {
            e.preventDefault();
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            fetch('api/auth_login.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ email, password })
            }).then(r => r.json()).then(res => {
                if (res.ok) {
                    this.isAuthenticated = true;
                    // Update top bar user info if available
                    const name = res.user?.full_name || '';
                    const dept = res.user?.department || '';
                    const initials = name ? name.split(' ').map(p => p[0]).join('').slice(0, 2).toUpperCase() : '';
                    document.querySelector('.user-avatar')?.replaceChildren(document.createTextNode(initials));
                    document.querySelector('.user-details h3')?.replaceChildren(document.createTextNode(name));
                    document.querySelector('.user-details p')?.replaceChildren(document.createTextNode(dept));
                    this.navigate('dashboard');
                } else {
                    alert(res.error || 'Login failed');
                }
            }).catch(() => alert('Network error'));
        });

        goToRegister?.addEventListener('click', (e) => {
            e.preventDefault();
            this.navigate('register');
        });
    }

    setupRegisterHandlers() {
        const registerForm = document.getElementById('registerForm');
        const goToLogin = document.getElementById('goToLogin');

        registerForm?.addEventListener('submit', (e) => {
            e.preventDefault();
            const password = document.getElementById('passwordReg').value;
            const confirmPassword = document.getElementById('confirmPassword').value;

            if (password !== confirmPassword) {
                alert('Passwords do not match!');
                return;
            }

            const payload = {
                full_name: document.getElementById('fullName').value,
                department: document.getElementById('department').value,
                email: document.getElementById('emailReg').value,
                employee_id: document.getElementById('employeeId').value,
                password
            };

            fetch('api/auth_register.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify(payload)
            }).then(r => r.json()).then(res => {
                if (res.ok) {
                    alert('Account created successfully!');
                    this.navigate('login');
                } else {
                    alert(res.error || 'Registration failed');
                }
            }).catch(() => alert('Network error'));
        });

        goToLogin?.addEventListener('click', (e) => {
            e.preventDefault();
            this.navigate('login');
        });
    }

    setupDashboardHandlers() {
        const navItems = document.querySelectorAll('.nav-item[data-page]');
        const logoutBtn = document.getElementById('logoutBtn');


        navItems.forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const page = item.getAttribute('data-page');

                navItems.forEach(nav => nav.classList.remove('active'));
                item.classList.add('active');

                this.updatePageContent(page);
                this.updateTopbarTitle(page);
            });
        });

        logoutBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            fetch('api/auth_logout.php', { method: 'POST', credentials: 'include' })
                .finally(() => {
                    this.isAuthenticated = false;
                    this.navigate('login');
                });
        });
    }

    updatePageContent(page) {
        const pageContent = document.getElementById('pageContent');
        if (!pageContent) return;

        // Get template from HTML
        const templateId = `template${page.charAt(0).toUpperCase() + page.slice(1)}`;
        const template = document.getElementById(templateId);

        if (template) {
            pageContent.innerHTML = template.innerHTML;

            // Setup handlers for specific pages
            if (page === 'dashboard' || page === 'home') {
                this.setupHomeHandlers();
            } else if (page === 'upload') {
                this.setupUploadHandlers();
            } else if (page === 'settings') {
                this.setupSettingsHandlers();
            } else if (page === 'correction') {
                this.setupCorrectionHandlers();
            } else if (page === 'results') {
                this.setupResultsHandlers();
            } else if (page === 'reports') {
                this.setupReportsHandlers();
            } else if (page === 'students') {
                this.setupStudentsHandlers();
            }
        }
    }

    updateTopbarTitle(page) {
        const mainHeader = document.querySelector('.main-header h2');
        if (!mainHeader) return;

        const titleMap = {
            dashboard: 'Dashboard',
            upload: 'Upload Exams',
            correction: 'Exam Correction',
            results: 'Results',
            students: 'Students',
            reports: 'Reports',
            settings: 'Settings'
        };

        mainHeader.textContent = titleMap[page] || 'Dashboard';
    }

    setupHomeHandlers() {
        console.log('📊 Loading dashboard statistics...');

        // Load dashboard statistics
        fetch('api/get_dashboard_stats.php', {
            method: 'GET',
            credentials: 'include'
        })
            .then(r => r.json())
            .then(res => {
                console.log('Dashboard API response:', res);
                if (res.ok) {
                    this.updateDashboardStats(res.stats);
                    this.updateRecentExams(res.recent_exams);
                } else {
                    console.error('Dashboard API error:', res.error);
                }
            })
            .catch(err => {
                console.error('Error loading dashboard stats:', err);
            });
    }

    updateDashboardStats(stats) {
        // Update stat cards
        const statCards = document.querySelectorAll('.stat-card .stat-value');
        console.log('Found stat cards:', statCards.length);
        console.log('Stats to display:', stats);

        if (statCards.length >= 4) {
            statCards[0].textContent = stats.total_exams;
            statCards[1].textContent = stats.graded;
            statCards[2].textContent = stats.pending;
            statCards[3].textContent = stats.total_students;
            console.log('✅ Dashboard stats updated!');
        } else {
            console.warn('⚠️ Not enough stat cards found');
        }
    }

    updateRecentExams(exams) {
        const tbody = document.getElementById('recentExamsTableBody');
        console.log('Recent exams tbody:', tbody);
        console.log('Exams to display:', exams);

        if (!tbody) {
            console.warn('⚠️ recentExamsTableBody not found');
            return;
        }

        if (!exams || exams.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; padding: 20px; color: #64748b;">No recent exams found</td></tr>';
            return;
        }

        tbody.innerHTML = exams.map(exam => {
            const statusClass = exam.status === 'Completed' ? 'badge-success' : 'badge-warning';
            const statusText = exam.status === 'Completed' ? 'Completed' : 'In Progress';

            return `
                <tr>
                    <td>${exam.name}</td>
                    <td>${exam.date}</td>
                    <td>${exam.students}</td>
                    <td><span class="badge ${statusClass}">${statusText}</span></td>
                    <td><button class="btn btn-sm btn-primary" onclick="alert('View exam ${exam.id}')">View</button></td>
                </tr>
            `;
        }).join('');

        console.log('✅ Recent exams updated!');
    }

    setupUploadHandlers() {
        const uploadArea = document.getElementById('uploadArea');
        const fileInput = document.getElementById('fileInput');
        const fileList = document.getElementById('fileList');
        const uploadForm = document.getElementById('uploadForm');
        const clearFilesBtn = document.getElementById('clearFiles');

        let selectedFiles = [];


        uploadArea?.addEventListener('click', () => fileInput?.click());

        uploadArea?.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        });

        uploadArea?.addEventListener('dragleave', () => {
            uploadArea.classList.remove('dragover');
        });

        uploadArea?.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
            const files = Array.from(e.dataTransfer.files);
            handleFiles(files);
        });

        fileInput?.addEventListener('change', (e) => {
            const files = Array.from(e.target.files);
            handleFiles(files);
        });

        const handleFiles = (files) => {
            selectedFiles = [...selectedFiles, ...files];
            renderFileList();
        };

        const renderFileList = () => {
            if (!fileList) return;

            if (selectedFiles.length === 0) {
                fileList.innerHTML = '';
                return;
            }


            fileList.innerHTML = selectedFiles.map((file, index) => `
                <div class="file-item">
                    <div class="file-info">
                        <div class="file-icon">📄</div>
                        <div class="file-details">
                            <h4>${file.name}</h4>
                            <p>${(file.size / 1024 / 1024).toFixed(2)} MB</p>
                        </div>
                    </div>
                    <button class="btn btn-sm btn-danger" onclick="window.removeFile(${index})">Remove</button>
                </div>
            `).join('');
        };

        window.removeFile = (index) => {
            selectedFiles.splice(index, 1);
            renderFileList();
        };

        clearFilesBtn?.addEventListener('click', () => {
            selectedFiles = [];
            renderFileList();
            if (fileInput) fileInput.value = '';
        });

        uploadForm?.addEventListener('submit', (e) => {
            e.preventDefault();

            if (selectedFiles.length === 0) {
                alert('Please select at least one file to upload');
                return;
            }

            const fd = new FormData();
            fd.append('exam_name', document.getElementById('examName').value);
            fd.append('exam_date', document.getElementById('examDate').value);
            fd.append('exam_type', document.getElementById('examType').value);
            selectedFiles.forEach((f) => fd.append('files[]', f));

            fetch('api/upload_exam.php', {
                method: 'POST',
                body: fd,
                credentials: 'include'
            }).then(r => r.json()).then(res => {
                if (res.ok) {
                    alert(`Uploaded ${res.files.length} file(s) to exam #${res.exam_id}`);
                    selectedFiles = [];
                    renderFileList();
                    uploadForm.reset();
                    if (fileInput) fileInput.value = '';
                } else {
                    alert(res.error || 'Upload failed');
                }
            }).catch(() => alert('Network error'));
        });
    }

    setupSettingsHandlers() {
        const settingsForm = document.getElementById('settingsForm');

        settingsForm?.addEventListener('submit', (e) => {
            e.preventDefault();

            const currentPassword = document.getElementById('currentPassword').value;
            const newPassword = document.getElementById('newPassword').value;
            const confirmNewPassword = document.getElementById('confirmNewPassword').value;

            if (newPassword && newPassword !== confirmNewPassword) {
                alert('New passwords do not match!');
                return;
            }

            const payload = {
                full_name: document.getElementById('settingsName').value,
                department: document.getElementById('settingsDepartment').value,
                email: document.getElementById('settingsEmail').value,
                current_password: currentPassword,
                new_password: newPassword
            };

            fetch('api/settings_update.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify(payload)
            }).then(r => r.json()).then(res => {
                if (res.ok) {
                    alert('Settings saved successfully!');
                } else {
                    alert(res.error || 'Failed to save settings');
                }
            }).catch(() => alert('Network error'));
        });
    }

    setupCorrectionHandlers() {
        const studentSelect = document.getElementById('studentSelect');
        const selectedStudentInfo = document.getElementById('selectedStudentInfo');
        const startCorrectionBtn = document.getElementById('startCorrectionBtn');
        const studentSelectionCard = document.getElementById('studentSelectionCard');
        const correctionContentCard = document.getElementById('correctionContentCard');

        let studentsList = [];
        let selectedStudent = null;
        let allStudentIds = []; // Store all student IDs from ZIP files

        // Load student IDs from ZIP/RAR files
        const loadStudentIdsFromZips = () => {
            console.log('Loading student IDs from ZIP files...');
            fetch('api/get_zip_files.php', {
                method: 'GET',
                credentials: 'include'
            })
                .then(r => {
                    console.log('Response status:', r.status);
                    return r.json();
                })
                .then(res => {
                    console.log('ZIP files response:', res);
                    if (res.ok && res.files) {
                        // Collect all student IDs from all ZIP files
                        allStudentIds = [];
                        res.files.forEach(file => {
                            console.log(`Processing file: ${file.file_name}, found ${file.total_students} student IDs`);
                            if (file.student_ids && file.student_ids.length > 0) {
                                file.student_ids.forEach(sid => {
                                    if (!allStudentIds.find(s => s.student_id === sid)) {
                                        allStudentIds.push({
                                            student_id: sid,
                                            file_id: file.file_id,
                                            exam_id: file.exam_id,
                                            exam_name: file.exam_name,
                                            file_name: file.file_name
                                        });
                                    }
                                });
                            }
                        });

                        console.log(`Total unique student IDs found: ${allStudentIds.length}`);

                        // Also load students from database
                        loadStudentsFromDatabase();
                    } else {
                        console.log('No ZIP files found or error:', res.error);
                        // If no ZIP files, just load from database
                        loadStudentsFromDatabase();
                    }
                })
                .catch(err => {
                    console.error('Error loading ZIP files:', err);
                    // On error, just load from database
                    loadStudentsFromDatabase();
                });
        };

        // Load students list from database
        const loadStudentsFromDatabase = () => {
            fetch('api/students_list.php', {
                method: 'GET',
                credentials: 'include'
            })
                .then(r => r.json())
                .then(res => {
                    if (res.ok && res.students) {
                        studentsList = res.students;
                        populateStudentSelect();
                    } else {
                        // Even if database fails, show IDs from ZIP files
                        populateStudentSelect();
                    }
                })
                .catch(() => {
                    // Even on error, show IDs from ZIP files
                    populateStudentSelect();
                });
        };

        // Populate student select dropdown
        const populateStudentSelect = () => {
            if (!studentSelect) return;

            // Clear existing options
            studentSelect.innerHTML = '<option value="">-- Select a student ID --</option>';

            // First, add student IDs from ZIP files
            if (allStudentIds.length > 0) {
                // Group by exam if multiple exams
                const groupedByExam = {};
                allStudentIds.forEach(item => {
                    const key = `${item.exam_id}_${item.exam_name}`;
                    if (!groupedByExam[key]) {
                        groupedByExam[key] = {
                            exam_id: item.exam_id,
                            exam_name: item.exam_name,
                            student_ids: []
                        };
                    }
                    if (!groupedByExam[key].student_ids.find(s => s.student_id === item.student_id)) {
                        groupedByExam[key].student_ids.push({
                            student_id: item.student_id,
                            file_id: item.file_id,
                            file_name: item.file_name
                        });
                    }
                });

                // Add optgroup for each exam
                Object.values(groupedByExam).forEach(group => {
                    const optgroup = document.createElement('optgroup');
                    optgroup.label = `${group.exam_name} (${group.student_ids.length} students)`;

                    group.student_ids.forEach(item => {
                        // Try to find student info from database
                        const dbStudent = studentsList.find(s => s.student_number === item.student_id);
                        const option = document.createElement('option');
                        option.value = dbStudent ? dbStudent.id : `zip_${item.student_id}_${item.exam_id}_${item.file_id}`;
                        option.textContent = dbStudent
                            ? `${dbStudent.full_name} (${item.student_id})`
                            : `Student ID: ${item.student_id} (from ${item.file_name})`;
                        option.setAttribute('data-student-id', item.student_id);
                        option.setAttribute('data-student-name', dbStudent ? dbStudent.full_name : `Student ${item.student_id}`);
                        option.setAttribute('data-student-dept', dbStudent ? (dbStudent.department || '-') : '-');
                        option.setAttribute('data-exam-id', group.exam_id);
                        option.setAttribute('data-file-id', item.file_id);
                        option.setAttribute('data-is-zip', 'true');
                        optgroup.appendChild(option);
                    });

                    studentSelect.appendChild(optgroup);
                });
            }

            // Then add students from database (if not already added)
            if (studentsList.length > 0) {
                const existingIds = new Set(allStudentIds.map(s => s.student_id));
                const dbOnlyStudents = studentsList.filter(s => !existingIds.has(s.student_number));

                if (dbOnlyStudents.length > 0) {
                    const optgroup = document.createElement('optgroup');
                    optgroup.label = `Other Students (${dbOnlyStudents.length})`;

                    dbOnlyStudents.forEach(student => {
                        const option = document.createElement('option');
                        option.value = student.id;
                        option.textContent = `${student.full_name} (${student.student_number})`;
                        option.setAttribute('data-student-id', student.student_number);
                        option.setAttribute('data-student-name', student.full_name);
                        option.setAttribute('data-student-dept', student.department || '-');
                        option.setAttribute('data-is-zip', 'false');
                        optgroup.appendChild(option);
                    });

                    studentSelect.appendChild(optgroup);
                }
            }

            // If no students at all
            if (allStudentIds.length === 0 && studentsList.length === 0) {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = '-- No students found. Please upload a ZIP file first --';
                option.disabled = true;
                studentSelect.appendChild(option);
            }
        };

        // Handle student selection change
        studentSelect?.addEventListener('change', (e) => {
            const selectedOption = e.target.options[e.target.selectedIndex];
            if (e.target.value === '' || !selectedOption) {
                selectedStudentInfo.style.display = 'none';
                startCorrectionBtn.disabled = true;
                selectedStudent = null;
                return;
            }

            const isFromZip = selectedOption.getAttribute('data-is-zip') === 'true';
            const studentIdStr = selectedOption.getAttribute('data-student-id');
            const examId = selectedOption.getAttribute('data-exam-id') || '';
            const fileId = selectedOption.getAttribute('data-file-id') || '';

            selectedStudent = {
                id: isFromZip ? null : e.target.value, // null if from ZIP (we'll use student_id string)
                student_id: studentIdStr,
                full_name: selectedOption.getAttribute('data-student-name'),
                department: selectedOption.getAttribute('data-student-dept'),
                exam_id: examId,
                file_id: fileId,
                is_from_zip: isFromZip
            };

            // Show selected student info
            document.getElementById('selectedStudentName').textContent = selectedStudent.full_name;
            document.getElementById('selectedStudentId').textContent = selectedStudent.student_id;
            document.getElementById('selectedStudentDept').textContent = selectedStudent.department;
            selectedStudentInfo.style.display = 'block';
            startCorrectionBtn.disabled = false;
        });

        // Handle start correction button
        startCorrectionBtn?.addEventListener('click', () => {
            if (!selectedStudent) {
                alert('Please select a student first');
                return;
            }

            // Hide selection card and show correction content
            if (studentSelectionCard) studentSelectionCard.style.display = 'none';
            if (correctionContentCard) correctionContentCard.style.display = 'block';

            // Update correction content with selected student info
            document.getElementById('correctionStudentName').textContent = selectedStudent.full_name;
            document.getElementById('correctionStudentId').textContent = selectedStudent.student_id;

            // Load correction data for the selected student
            // If from ZIP, use student_id string and exam_id/file_id
            if (selectedStudent.is_from_zip) {
                loadCorrectionDataFromZip(selectedStudent.student_id, selectedStudent.exam_id, selectedStudent.file_id);
            } else {
                loadCorrectionData(selectedStudent.id);
            }
        });

        // Handle back to student selection button
        const backToStudentSelectionBtn = document.getElementById('backToStudentSelection');
        backToStudentSelectionBtn?.addEventListener('click', () => {
            // Show selection card and hide correction content
            if (studentSelectionCard) studentSelectionCard.style.display = 'block';
            if (correctionContentCard) correctionContentCard.style.display = 'none';

            // Reset selection
            if (studentSelect) studentSelect.value = '';
            selectedStudentInfo.style.display = 'none';
            startCorrectionBtn.disabled = true;
            selectedStudent = null;
        });

        // Load correction data for a student from ZIP file
        const loadCorrectionDataFromZip = (studentIdStr, examId, fileId) => {
            // Show loading state
            const correctionContent = document.getElementById('correctionContentCard');
            if (correctionContent) {
                correctionContent.innerHTML = '<div style="padding: 24px; text-align: center;"><p>Loading correction data...</p></div>';
            }

            // First, try to find student in database by student_id string
            fetch(`api/get_student.php?student_id=${encodeURIComponent(studentIdStr)}`, {
                method: 'GET',
                credentials: 'include'
            })
                .then(r => r.json())
                .then(studentRes => {
                    let studentDbId = null;
                    if (studentRes.ok && studentRes.student) {
                        studentDbId = studentRes.student.id;
                    }

                    // Now load correction data
                    let url = `api/get_student_correction.php?`;
                    if (studentDbId) {
                        url += `student_id=${studentDbId}`;
                    } else {
                        // Use student_id string directly
                        url += `student_id=${studentIdStr}`;
                    }
                    if (examId) url += `&exam_id=${examId}`;
                    if (fileId) url += `&file_id=${fileId}`;

                    return fetch(url, {
                        method: 'GET',
                        credentials: 'include'
                    });
                })
                .then(r => r.json())
                .then(res => {
                    if (res.ok && res.papers && res.papers.length > 0) {
                        // Use the first paper (most recent)
                        const paper = res.papers[0];
                        displayCorrectionPaper(paper, res.student);
                    } else {
                        // Try to load using student_id string directly
                        fetch(`api/get_student_correction.php?student_id=${encodeURIComponent(studentIdStr)}&exam_id=${examId}`, {
                            method: 'GET',
                            credentials: 'include'
                        })
                            .then(r2 => r2.json())
                            .then(res2 => {
                                if (res2.ok && res2.papers && res2.papers.length > 0) {
                                    const paper = res2.papers[0];
                                    displayCorrectionPaper(paper, res2.student);
                                } else {
                                    // Show message about processing OCR
                                    const message = `No exam papers found for Student ID: ${studentIdStr}.\n\n` +
                                        'This could mean:\n' +
                                        '1. The file needs to be processed with OCR first\n' +
                                        '2. The student ID was not found in the ZIP file structure\n' +
                                        '3. Please process the ZIP file with OCR before correction\n\n' +
                                        'Would you like to process the file now?';

                                    if (confirm(message)) {
                                        // Trigger OCR processing
                                        if (fileId && examId) {
                                            processOCRForFile(fileId, examId, studentIdStr);
                                        }
                                    }

                                    // Show selection card again
                                    if (studentSelectionCard) studentSelectionCard.style.display = 'block';
                                    if (correctionContentCard) correctionContentCard.style.display = 'none';
                                }
                            })
                            .catch(() => {
                                alert('Network error while loading correction data');
                                if (studentSelectionCard) studentSelectionCard.style.display = 'block';
                                if (correctionContentCard) correctionContentCard.style.display = 'none';
                            });
                    }
                })
                .catch(() => {
                    alert('Network error while loading correction data');
                    if (studentSelectionCard) studentSelectionCard.style.display = 'block';
                    if (correctionContentCard) correctionContentCard.style.display = 'none';
                });
        };

        // Process OCR for a file
        const processOCRForFile = (fileId, examId, studentIdStr) => {
            fetch('api/process_ocr_fastapi.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({
                    exam_id: examId,
                    file_id: fileId
                })
            })
                .then(r => r.json())
                .then(res => {
                    if (res.ok) {
                        alert('OCR processing started! Please wait a moment and try again.');
                        // Reload student IDs after processing
                        setTimeout(() => {
                            loadStudentIdsFromZips();
                        }, 2000);
                    } else {
                        alert('Failed to start OCR processing: ' + (res.error || 'Unknown error'));
                    }
                })
                .catch(() => {
                    alert('Network error while starting OCR processing');
                });
        };

        // Load correction data for a student (from database)
        const loadCorrectionData = (studentId) => {
            // Show loading state
            const correctionContent = document.getElementById('correctionContentCard');
            if (correctionContent) {
                correctionContent.innerHTML = '<div style="padding: 24px; text-align: center;"><p>Loading correction data...</p></div>';
            }

            fetch(`api/get_student_correction.php?student_id=${studentId}`, {
                method: 'GET',
                credentials: 'include'
            })
                .then(r => r.json())
                .then(res => {
                    if (res.ok && res.papers && res.papers.length > 0) {
                        // Use the first paper (most recent)
                        const paper = res.papers[0];
                        displayCorrectionPaper(paper, res.student);
                    } else {
                        // Show a more helpful message
                        const message = 'No exam papers found for this student. ' +
                            'This could mean:\n' +
                            '1. Files were uploaded but not linked to this student\n' +
                            '2. Files need to be processed with OCR first\n' +
                            '3. No files have been uploaded yet\n\n' +
                            'Please check the uploads or process the files.';
                        alert(message);
                        // Show selection card again
                        if (studentSelectionCard) studentSelectionCard.style.display = 'block';
                        if (correctionContentCard) correctionContentCard.style.display = 'none';
                    }
                })
                .catch(() => {
                    alert('Network error while loading correction data');
                    if (studentSelectionCard) studentSelectionCard.style.display = 'block';
                    if (correctionContentCard) correctionContentCard.style.display = 'none';
                });
        };

        // Display correction paper
        let currentPaper = null;
        let currentQuestionIndex = 0;
        let currentQuestions = [];

        const displayCorrectionPaper = (paper, student) => {
            currentPaper = paper;
            currentQuestions = paper.questions || [];
            currentQuestionIndex = 0;

            // Restore correction content HTML
            const correctionContentCard = document.getElementById('correctionContentCard');
            if (!correctionContentCard) return;

            // Update exam name
            document.getElementById('correctionExamName').textContent = paper.exam_name;

            // Update student info
            document.getElementById('correctionStudentName').textContent = student.full_name;
            document.getElementById('correctionStudentId').textContent = student.student_id;

            // Display first question or OCR text if no questions
            if (currentQuestions.length > 0) {
                displayQuestion(currentQuestions[0], 0);
                setupCorrectionButtons();
            } else {
                // If no questions, show OCR text directly
                const detectedTextEl = document.getElementById('detectedText');
                const aiAssessmentEl = document.getElementById('aiAssessment');

                if (detectedTextEl && paper.ocr_text) {
                    detectedTextEl.textContent = paper.ocr_text;
                } else if (detectedTextEl) {
                    detectedTextEl.textContent = 'No OCR text available yet. Please process the file first.';
                }

                if (aiAssessmentEl) {
                    if (paper.ai_assessment) {
                        aiAssessmentEl.innerHTML = paper.ai_assessment.split('\n').map(line => `<p>${line}</p>`).join('');
                    } else {
                        aiAssessmentEl.innerHTML = '<p>AI assessment will be available after OCR processing.</p>';
                    }
                }

                // Hide question navigation
                document.getElementById('currentQuestionNum').textContent = '0';
                document.getElementById('totalQuestions').textContent = '0';

                // Disable score input
                const scoreInput = document.getElementById('questionScore');
                if (scoreInput) {
                    scoreInput.disabled = true;
                    scoreInput.value = 0;
                }

                setupCorrectionButtons();
            }

            // Update total questions count
            document.getElementById('totalQuestions').textContent = currentQuestions.length;
        };

        // Display a question
        const displayQuestion = (question, index) => {
            currentQuestionIndex = index;

            // Update question number
            document.getElementById('currentQuestionNum').textContent = index + 1;

            // Update question display
            const detectedTextEl = document.getElementById('detectedText');
            const aiAssessmentEl = document.getElementById('aiAssessment');
            const scoreInput = document.getElementById('questionScore');

            if (detectedTextEl) {
                // Priority: student_answer (from DB) > answer.detected_text > answer.answer_text
                const detectedText = question.student_answer ||
                    question.answer?.detected_text ||
                    question.answer?.answer_text ||
                    'No text detected yet.';
                detectedTextEl.textContent = detectedText;
                console.log('📝 Detected text:', detectedText);
            }

            if (aiAssessmentEl) {
                if (question.answer?.ai_feedback) {
                    aiAssessmentEl.innerHTML = question.answer.ai_feedback.split('\n').map(line => {
                        if (line.trim().startsWith('✅')) {
                            return `<p style="color: #10b981;">${line}</p>`;
                        } else if (line.trim().startsWith('⚠️') || line.trim().startsWith('❌')) {
                            return `<p style="color: #f59e0b;">${line}</p>`;
                        }
                        return `<p>${line}</p>`;
                    }).join('');
                } else {
                    aiAssessmentEl.innerHTML = '<p>AI assessment will be available after OCR processing.</p>';
                }
            }

            if (scoreInput) {
                scoreInput.value = question.score || question.answer?.marks_awarded || 0;
                scoreInput.max = question.max_score || question.max_marks || 10;
                scoreInput.setAttribute('data-question-id', question.question_id);
                document.getElementById('maxScoreDisplay').textContent = `/ ${scoreInput.max}`;
            }

            // Update image/file preview based on file type
            const imageContainer = document.querySelector('.answer-preview');
            const imageEl = document.getElementById('studentAnswerImage');

            // Create a placeholder SVG as data URI (works offline)
            const placeholderSVG = 'data:image/svg+xml;base64,' + btoa(`
                <svg width="600" height="400" xmlns="http://www.w3.org/2000/svg">
                    <rect width="600" height="400" fill="#f3f4f6"/>
                    <text x="300" y="200" text-anchor="middle" font-family="Arial" font-size="18" fill="#6b7280">
                        No File Available
                    </text>
                </svg>
            `);

            console.log('📄 Displaying correction paper:', currentPaper);
            console.log('👤 Student info:', selectedStudent);
            console.log(`✅ Loaded ${currentQuestions.length} questions`);
            console.log(`📝 Displaying question ${index + 1}:`, question);

            // Priority 1: Check if question has answer_image_path from OCR results
            if (question.answer_image_path) {
                console.log('Loading student answer image:', question.answer_image_path);
                if (imageEl) {
                    imageEl.src = question.answer_image_path;
                    imageEl.style.display = 'block';
                    imageEl.onerror = function () {
                        if (this.src !== placeholderSVG) {
                            console.warn('❌ Failed to load image:', question.answer_image_path);
                            this.onerror = null;
                            this.src = placeholderSVG;
                        }
                    };
                    imageEl.onload = function () {
                        console.log('✓ Image loaded successfully:', question.answer_image_path);
                    };
                }
            }
            // Priority 2: Fallback to paper file path (original uploaded file)
            else if (imageContainer && currentPaper.paper_file_path) {
                console.log('No OCR answer image found, using original file:', currentPaper.paper_file_path);
                const fileType = currentPaper.paper_file_type || '';
                const filePath = currentPaper.paper_file_path;
                const fileName = currentPaper.paper_file_name || currentPaper.original_file_name || 'Unknown file';

                // Ensure path is correct
                let fullPath = filePath;
                if (!fullPath.startsWith('/') && !fullPath.startsWith('http')) {
                    if (!fullPath.startsWith('uploads/')) {
                        fullPath = 'uploads/' + fullPath.replace(/^uploads\//, '');
                    }
                }

                // Clear existing content
                const existingPreview = imageContainer.querySelector('.file-preview-content');
                if (existingPreview) {
                    existingPreview.remove();
                }

                // Create preview based on file type
                const previewDiv = document.createElement('div');
                previewDiv.className = 'file-preview-content';

                if (fileType === 'image' || /\.(jpg|jpeg|png|gif|webp)$/i.test(fileName)) {
                    // Image file - display directly
                    if (imageEl) {
                        imageEl.src = fullPath;
                        imageEl.style.display = 'block';
                        imageEl.onerror = function () {
                            if (this.src !== placeholderSVG) {
                                console.warn('Failed to load image:', fullPath);
                                this.onerror = null;
                                this.src = placeholderSVG;
                            }
                        };
                        imageEl.onload = function () {
                            console.log('Image loaded successfully:', fullPath);
                        };
                    }
                } else if (fileType === 'pdf' || /\.pdf$/i.test(fileName)) {
                    // PDF file - use embed or iframe
                    if (imageEl) imageEl.style.display = 'none';
                    previewDiv.innerHTML = `
                        <div style="width: 100%; height: 400px; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden;">
                            <iframe src="${fullPath}" style="width: 100%; height: 100%; border: none;" type="application/pdf">
                                <p style="padding: 20px; text-align: center;">Your browser does not support PDFs. 
                                <a href="${fullPath}" target="_blank">Click here to download the PDF</a></p>
                            </iframe>
                        </div>
                        <p style="margin-top: 12px; color: #6b7280; font-size: 14px;">
                            <strong>File:</strong> ${fileName} 
                            <a href="${fullPath}" target="_blank" style="margin-left: 12px; color: #2563eb;">Download</a>
                        </p>
                    `;
                    imageContainer.appendChild(previewDiv);
                } else if (fileType === 'zip' || /\.zip$/i.test(fileName)) {
                    // ZIP file - show info and download link
                    if (imageEl) imageEl.style.display = 'none';
                    previewDiv.innerHTML = `
                        <div style="width: 100%; padding: 40px; text-align: center; background-color: #f9fafb; border-radius: 8px; border: 2px dashed #d1d5db;">
                            <div style="font-size: 48px; margin-bottom: 16px;">📦</div>
                            <h3 style="margin: 0 0 8px 0; color: #111827;">ZIP Archive File</h3>
                            <p style="margin: 0 0 24px 0; color: #6b7280;">${fileName}</p>
                            <div style="display: flex; gap: 12px; justify-content: center;">
                                <a href="${fullPath}" download class="btn btn-primary" style="text-decoration: none; display: inline-block;">
                                    Download ZIP
                                </a>
                                <button class="btn btn-secondary" onclick="alert('ZIP file contains multiple images. Please extract it first or process it with OCR.')">
                                    View Info
                                </button>
                            </div>
                            <p style="margin-top: 16px; color: #6b7280; font-size: 12px;">
                                ZIP files contain multiple exam pages. Process with OCR to extract individual pages.
                            </p>
                        </div>
                    `;
                    imageContainer.appendChild(previewDiv);
                } else if (fileType === 'rar' || /\.rar$/i.test(fileName)) {
                    // RAR file - show info and download link
                    if (imageEl) imageEl.style.display = 'none';
                    previewDiv.innerHTML = `
                        <div style="width: 100%; padding: 40px; text-align: center; background-color: #f9fafb; border-radius: 8px; border: 2px dashed #d1d5db;">
                            <div style="font-size: 48px; margin-bottom: 16px;">📦</div>
                            <h3 style="margin: 0 0 8px 0; color: #111827;">RAR Archive File</h3>
                            <p style="margin: 0 0 24px 0; color: #6b7280;">${fileName}</p>
                            <div style="display: flex; gap: 12px; justify-content: center;">
                                <a href="${fullPath}" download class="btn btn-primary" style="text-decoration: none; display: inline-block;">
                                    Download RAR
                                </a>
                                <button class="btn btn-secondary" onclick="alert('RAR file contains multiple images. Please extract it first or process it with OCR.')">
                                    View Info
                                </button>
                            </div>
                            <p style="margin-top: 16px; color: #6b7280; font-size: 12px;">
                                RAR files contain multiple exam pages. Process with OCR to extract individual pages.
                            </p>
                        </div>
                    `;
                    imageContainer.appendChild(previewDiv);
                } else {
                    // Unknown file type - show download link
                    if (imageEl) imageEl.style.display = 'none';
                    previewDiv.innerHTML = `
                        <div style="width: 100%; padding: 40px; text-align: center; background-color: #f9fafb; border-radius: 8px; border: 2px dashed #d1d5db;">
                            <div style="font-size: 48px; margin-bottom: 16px;">📄</div>
                            <h3 style="margin: 0 0 8px 0; color: #111827;">File Available</h3>
                            <p style="margin: 0 0 24px 0; color: #6b7280;">${fileName}</p>
                            <a href="${fullPath}" download class="btn btn-primary" style="text-decoration: none; display: inline-block;">
                                Download File
                            </a>
                        </div>
                    `;
                    imageContainer.appendChild(previewDiv);
                }
            } else if (imageEl) {
                // No file path - show placeholder
                console.warn('⚠️ No answer image or file path available for this question');
                imageEl.src = placeholderSVG;
                imageEl.style.display = 'block';
            }
        };

        // Setup button handlers for correction
        const setupCorrectionButtons = () => {
            // Accept & Next button
            const acceptBtn = document.querySelector('.btn-success');
            if (acceptBtn && !acceptBtn.hasAttribute('data-listener')) {
                acceptBtn.setAttribute('data-listener', 'true');
                acceptBtn.addEventListener('click', () => {
                    saveCurrentQuestionScore().then(() => {
                        moveToNextQuestion();
                    });
                });
            }

            // Skip button
            const skipBtn = document.querySelector('.btn-secondary:not(#backToStudentSelection)');
            if (skipBtn && !skipBtn.hasAttribute('data-listener')) {
                skipBtn.setAttribute('data-listener', 'true');
                skipBtn.addEventListener('click', () => {
                    moveToNextQuestion();
                });
            }

            // Mark for Review button
            const reviewBtn = document.querySelector('.btn-danger');
            if (reviewBtn && !reviewBtn.hasAttribute('data-listener')) {
                reviewBtn.setAttribute('data-listener', 'true');
                reviewBtn.addEventListener('click', () => {
                    saveCurrentQuestionScore('review').then(() => {
                        moveToNextQuestion();
                    });
                });
            }
        };

        // Save current question score
        const saveCurrentQuestionScore = (status = 'graded') => {
            if (!currentPaper || currentQuestions.length === 0) {
                return Promise.resolve();
            }

            const question = currentQuestions[currentQuestionIndex];
            const scoreInput = document.getElementById('questionScore');
            const marksAwarded = parseFloat(scoreInput?.value || 0);

            // Prepare request body
            const requestBody = {
                question_id: question.question_id,
                marks_awarded: marksAwarded,
                status: status
            };

            // If paper_id exists, use it; otherwise use file_id
            if (currentPaper.paper_id) {
                requestBody.paper_id = currentPaper.paper_id;
            } else if (currentPaper.paper_file_id) {
                requestBody.file_id = currentPaper.paper_file_id;
            } else {
                console.error('No paper_id or file_id available');
                return Promise.reject('No paper_id or file_id available');
            }

            return fetch('api/save_question_score.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify(requestBody)
            })
                .then(r => r.json())
                .then(res => {
                    if (res.ok) {
                        // Update question answer locally
                        if (!question.answer) {
                            question.answer = {};
                        }
                        question.answer.marks_awarded = marksAwarded;
                        question.answer.status = status;
                        return res;
                    } else {
                        alert(res.error || 'Failed to save score');
                        throw new Error(res.error);
                    }
                })
                .catch(err => {
                    console.error('Error saving score:', err);
                    alert('Failed to save score. Please try again.');
                });
        };

        // Move to next question
        const moveToNextQuestion = () => {
            if (currentQuestionIndex < currentQuestions.length - 1) {
                displayQuestion(currentQuestions[currentQuestionIndex + 1], currentQuestionIndex + 1);
                setupCorrectionButtons();
            } else {
                if (confirm('You have completed all questions. Would you like to select another student?')) {
                    // Go back to student selection
                    if (studentSelectionCard) studentSelectionCard.style.display = 'block';
                    if (correctionContentCard) correctionContentCard.style.display = 'none';
                    if (studentSelect) studentSelect.value = '';
                    selectedStudentInfo.style.display = 'none';
                    startCorrectionBtn.disabled = true;
                    selectedStudent = null;
                }
            }
        };

        // Setup back button handler
        const setupBackButton = () => {
            const backBtn = document.getElementById('backToStudentSelection');
            backBtn?.addEventListener('click', () => {
                if (studentSelectionCard) studentSelectionCard.style.display = 'block';
                if (correctionContentCard) correctionContentCard.style.display = 'none';
                if (studentSelect) studentSelect.value = '';
                selectedStudentInfo.style.display = 'none';
                startCorrectionBtn.disabled = true;
                selectedStudent = null;
            });
        };

        // Initialize: load student IDs from ZIP files when page is shown
        loadStudentIdsFromZips();
    }

    setupResultsHandlers() {
        // Get current exam_id from URL or default
        const urlParams = new URLSearchParams(window.location.search);
        const examId = urlParams.get('exam_id') || '';

        // Wait a bit for DOM to update
        setTimeout(() => {
            // Export Excel button - search in pageContent
            const pageContent = document.getElementById('pageContent');
            const exportExcelBtn = pageContent?.querySelector('.btn-success');

            if (exportExcelBtn && exportExcelBtn.textContent.trim().includes('Export Excel')) {
                exportExcelBtn.addEventListener('click', () => {
                    let url = 'api/export_results_excel.php';
                    if (examId) {
                        url += `?exam_id=${examId}`;
                    }
                    window.open(url, '_blank');
                });
            }

            // Export PDF button
            const exportPdfBtn = pageContent?.querySelector('.btn-secondary');
            if (exportPdfBtn && exportPdfBtn.textContent.trim().includes('Export PDF')) {
                exportPdfBtn.addEventListener('click', () => {
                    let url = 'api/export_results_pdf.php';
                    if (examId) {
                        url += `?exam_id=${examId}`;
                    }
                    window.open(url, '_blank');
                });
            }
        }, 100);
    }

    setupReportsHandlers() {
        // Get current exam_id from URL or default
        const urlParams = new URLSearchParams(window.location.search);
        const examId = urlParams.get('exam_id') || '';

        // Wait a bit for DOM to update
        setTimeout(() => {
            // Export Report button - search in pageContent
            const pageContent = document.getElementById('pageContent');
            const exportReportBtn = pageContent?.querySelector('#exportReportBtn') ||
                pageContent?.querySelector('.btn-primary');

            if (exportReportBtn && exportReportBtn.textContent.trim().includes('Export Report')) {
                exportReportBtn.addEventListener('click', () => {
                    let url = 'api/export_report.php';
                    if (examId) {
                        url += `?exam_id=${examId}`;
                    }
                    window.open(url, '_blank');
                });
            }
        }, 100);
    }

    setupStudentsHandlers() {
        // Wait a bit for DOM to update
        setTimeout(() => {
            const pageContent = document.getElementById('pageContent');
            const addStudentBtn = pageContent?.querySelector('.btn-primary');

            if (addStudentBtn && addStudentBtn.textContent.trim().includes('Add Student')) {
                addStudentBtn.addEventListener('click', () => {
                    this.showAddStudentPopup();
                });
            }

            // Load students list
            this.loadStudentsList();

            // Setup search functionality
            const searchInput = pageContent?.querySelector('input[placeholder*="Search"]');
            if (searchInput) {
                let searchTimeout;
                searchInput.addEventListener('input', (e) => {
                    clearTimeout(searchTimeout);
                    const query = e.target.value.trim();
                    searchTimeout = setTimeout(() => {
                        this.loadStudentsList(query);
                    }, 300);
                });
            }
        }, 100);
    }

    loadStudentsList(searchQuery = '') {
        const pageContent = document.getElementById('pageContent');
        if (!pageContent) return;

        const tbody = pageContent.querySelector('#templateStudents tbody') ||
            pageContent.querySelector('.table-container tbody');
        if (!tbody) return;

        // Show loading state
        tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 20px;">Loading students...</td></tr>';

        let url = 'api/students_list.php';
        if (searchQuery) {
            url += '?q=' + encodeURIComponent(searchQuery);
        }

        fetch(url, {
            method: 'GET',
            credentials: 'include'
        })
            .then(r => r.json())
            .then(res => {
                if (res.ok && res.students) {
                    this.renderStudentsTable(res.students, tbody);
                } else {
                    tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 20px; color: #f44336;">Failed to load students: ' + (res.error || 'Unknown error') + '</td></tr>';
                }
            })
            .catch(() => {
                tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 20px; color: #f44336;">Network error. Please try again.</td></tr>';
            });
    }

    renderStudentsTable(students, tbody) {
        if (!students || students.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 20px;">No students found.</td></tr>';
            return;
        }

        tbody.innerHTML = '';

        students.forEach(student => {
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${this.escapeHtml(student.student_number || '-')}</td>
                <td>${this.escapeHtml(student.full_name || '-')}</td>
                <td>${this.escapeHtml(student.email || '-')}</td>
                <td>${this.escapeHtml(student.department || '-')}</td>
                <td>${student.total_exams || 0}</td>
                <td>${student.average_percentage ? student.average_percentage + '%' : '-'}</td>
                <td>
                    <div class="btn-group">
                        <button class="btn btn-sm btn-primary view-student-btn" data-student-id="${student.id}">View</button>
                        <button class="btn btn-sm btn-secondary edit-student-btn" data-student-id="${student.id}">Edit</button>
                    </div>
                </td>
            `;
            tbody.appendChild(row);
        });

        // Add event listeners for View and Edit buttons
        tbody.querySelectorAll('.view-student-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const studentId = btn.getAttribute('data-student-id');
                this.showViewStudentPopup(studentId);
            });
        });

        tbody.querySelectorAll('.edit-student-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const studentId = btn.getAttribute('data-student-id');
                this.showEditStudentPopup(studentId);
            });
        });
    }

    async showViewStudentPopup(studentId) {
        try {
            const response = await fetch(`api/get_student.php?id=${studentId}`, {
                method: 'GET',
                credentials: 'include'
            });
            const res = await response.json();

            if (res.ok && res.student) {
                const student = res.student;
                const content = `
                    <div class="popup-info-item" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                        <span class="popup-info-label" style="display: block; font-weight: 600; color: #1e293b; margin-bottom: 4px;">Student ID:</span>
                        <span class="popup-info-value" style="color: #64748b;">${this.escapeHtml(student.student_number || '-')}</span>
                    </div>
                    <div class="popup-info-item" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                        <span class="popup-info-label" style="display: block; font-weight: 600; color: #1e293b; margin-bottom: 4px;">Full Name:</span>
                        <span class="popup-info-value" style="color: #64748b;">${this.escapeHtml(student.full_name || '-')}</span>
                    </div>
                    <div class="popup-info-item" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                        <span class="popup-info-label" style="display: block; font-weight: 600; color: #1e293b; margin-bottom: 4px;">Email:</span>
                        <span class="popup-info-value" style="color: #64748b;">${this.escapeHtml(student.email || '-')}</span>
                    </div>
                    <div class="popup-info-item" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                        <span class="popup-info-label" style="display: block; font-weight: 600; color: #1e293b; margin-bottom: 4px;">Department:</span>
                        <span class="popup-info-value" style="color: #64748b;">${this.escapeHtml(student.department || '-')}</span>
                    </div>
                    <div class="popup-info-item" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                        <span class="popup-info-label" style="display: block; font-weight: 600; color: #1e293b; margin-bottom: 4px;">Level:</span>
                        <span class="popup-info-value" style="color: #64748b;">${this.escapeHtml(student.level || '-')}</span>
                    </div>
                    <div class="popup-info-item" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                        <span class="popup-info-label" style="display: block; font-weight: 600; color: #1e293b; margin-bottom: 4px;">Total Exams:</span>
                        <span class="popup-info-value" style="color: #64748b;">${student.total_exams || 0}</span>
                    </div>
                    <div class="popup-info-item" style="margin-bottom: 16px; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                        <span class="popup-info-label" style="display: block; font-weight: 600; color: #1e293b; margin-bottom: 4px;">Average Score:</span>
                        <span class="popup-info-value" style="color: #64748b;">${student.average_percentage ? student.average_percentage + '%' : '-'}</span>
                    </div>
                `;
                showPopup('Student Profile', content);
            } else {
                alert(res.error || 'Failed to load student data');
            }
        } catch (error) {
            alert('Network error. Please try again.');
        }
    }

    async showEditStudentPopup(studentId) {
        try {
            const response = await fetch(`api/get_student.php?id=${studentId}`, {
                method: 'GET',
                credentials: 'include'
            });
            const res = await response.json();

            if (res.ok && res.student) {
                const student = res.student;
                const formHTML = `
                    <form id="editStudentForm" style="padding: 20px 0;">
                        <input type="hidden" id="editStudentId" value="${student.id}">
                        <div class="form-group" style="margin-bottom: 16px;">
                            <label for="editStudentIdField" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Student ID *</label>
                            <input type="text" id="editStudentIdField" class="form-control" value="${this.escapeHtml(student.student_number || '')}" required style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 16px;">
                            <label for="editStudentFullName" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Full Name *</label>
                            <input type="text" id="editStudentFullName" class="form-control" value="${this.escapeHtml(student.full_name || '')}" required style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 16px;">
                            <label for="editStudentEmail" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Email *</label>
                            <input type="email" id="editStudentEmail" class="form-control" value="${this.escapeHtml(student.email || '')}" required style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 16px;">
                            <label for="editStudentDepartment" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Department</label>
                            <input type="text" id="editStudentDepartment" class="form-control" value="${this.escapeHtml(student.department || '')}" style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 20px;">
                            <label for="editStudentLevel" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Level</label>
                            <select id="editStudentLevel" class="form-control" style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                                <option value="">-- Select Level --</option>
                                <option value="level1" ${student.level === 'level1' ? 'selected' : ''}>Level 1</option>
                                <option value="level2" ${student.level === 'level2' ? 'selected' : ''}>Level 2</option>
                                <option value="level3" ${student.level === 'level3' ? 'selected' : ''}>Level 3</option>
                                <option value="level4" ${student.level === 'level4' ? 'selected' : ''}>Level 4</option>
                            </select>
                        </div>
                        
                        <div class="btn-group" style="display: flex; gap: 10px; margin-top: 24px;">
                            <button type="submit" class="btn btn-primary" style="flex: 1; background-color: #213555;">Update Student</button>
                            <button type="button" class="btn btn-secondary" onclick="closePopup()" style="flex: 1; background-color: #3E5879;">Cancel</button>
                        </div>
                    </form>
                `;
                showPopup('Edit Student', formHTML);

                // Setup form submission
                const form = document.getElementById('editStudentForm');
                if (form) {
                    form.addEventListener('submit', (e) => {
                        e.preventDefault();
                        this.submitUpdateStudent();
                    });
                }
            } else {
                alert(res.error || 'Failed to load student data');
            }
        } catch (error) {
            alert('Network error. Please try again.');
        }
    }

    submitUpdateStudent() {
        const id = document.getElementById('editStudentId')?.value;
        const studentId = document.getElementById('editStudentIdField')?.value.trim();
        const fullName = document.getElementById('editStudentFullName')?.value.trim();
        const email = document.getElementById('editStudentEmail')?.value.trim();
        const department = document.getElementById('editStudentDepartment')?.value.trim();
        const level = document.getElementById('editStudentLevel')?.value.trim();

        if (!id || !studentId || !fullName || !email) {
            alert('Please fill in all required fields (Student ID, Full Name, and Email)');
            return;
        }

        // Disable submit button
        const submitBtn = document.querySelector('#editStudentForm button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Updating...';
        }

        fetch('api/update_student.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({
                id: parseInt(id),
                student_id: studentId,
                full_name: fullName,
                email: email,
                department: department || null,
                level: level || null
            })
        })
            .then(r => r.json())
            .then(res => {
                if (res.ok) {
                    alert('Student updated successfully!');
                    closePopup();
                    // Reload students list without full page reload
                    this.loadStudentsList();
                } else {
                    alert(res.error || 'Failed to update student');
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Update Student';
                    }
                }
            })
            .catch(() => {
                alert('Network error. Please try again.');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Update Student';
                }
            });
    }

    escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    showAddStudentPopup() {
        const formHTML = `
            <form id="addStudentForm" style="padding: 20px 0;">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="studentId" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Student ID *</label>
                    <input type="text" id="studentId" class="form-control" placeholder="e.g., 20210123" required style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                </div>
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="studentFullName" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Full Name *</label>
                    <input type="text" id="studentFullName" class="form-control" placeholder="e.g., John Smith" required style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                </div>
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="studentEmail" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Email *</label>
                    <input type="email" id="studentEmail" class="form-control" placeholder="e.g., john.smith@university.edu" required style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                </div>
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="studentDepartment" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Department</label>
                    <input type="text" id="studentDepartment" class="form-control" placeholder="e.g., Computer Science" style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                </div>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="studentLevel" style="display: block; margin-bottom: 8px; font-weight: 500; color: #1e293b;">Level</label>
                    <select id="studentLevel" class="form-control" style="color: #000; background: white; border: 2px solid #e2e8f0; border-radius: 8px; padding: 8px 12px;">
                        <option value="">-- Select Level --</option>
                        <option value="level1">Level 1</option>
                        <option value="level2">Level 2</option>
                        <option value="level3">Level 3</option>
                        <option value="level4">Level 4</option>
                    </select>
                </div>
                
                <div class="btn-group" style="display: flex; gap: 10px; margin-top: 24px;">
                    <button type="submit" class="btn btn-primary" style="flex: 1; background-color: #213555;">Add Student</button>
                    <button type="button" class="btn btn-secondary" onclick="closePopup()" style="flex: 1; background-color: #3E5879;">Cancel</button>
                </div>
            </form>
        `;

        showPopup('Add New Student', formHTML);

        // Setup form submission
        const form = document.getElementById('addStudentForm');
        if (form) {
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                this.submitAddStudent();
            });
        }
    }

    submitAddStudent() {
        const studentId = document.getElementById('studentId')?.value.trim();
        const fullName = document.getElementById('studentFullName')?.value.trim();
        const email = document.getElementById('studentEmail')?.value.trim();
        const department = document.getElementById('studentDepartment')?.value.trim();
        const level = document.getElementById('studentLevel')?.value.trim();

        if (!studentId || !fullName || !email) {
            alert('Please fill in all required fields (Student ID, Full Name, and Email)');
            return;
        }

        // Disable submit button
        const submitBtn = document.querySelector('#addStudentForm button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Adding...';
        }

        fetch('api/add_student.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({
                student_id: studentId,
                full_name: fullName,
                email: email,
                department: department || null,
                level: level || null
            })
        })
            .then(r => r.json())
            .then(res => {
                if (res.ok) {
                    alert('Student added successfully!');
                    closePopup();
                    // Reload students list without full page reload
                    this.loadStudentsList();
                } else {
                    alert(res.error || 'Failed to add student');
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Add Student';
                    }
                }
            })
            .catch(() => {
                alert('Network error. Please try again.');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Add Student';
                }
            });
    }
}

// Popup Modal Functions
function showPopup(title, content) {
    const popupModal = document.getElementById('popupModal');
    const popupTitle = document.getElementById('popupTitle');
    const popupBody = document.getElementById('popupBody');

    if (popupModal && popupTitle && popupBody) {
        popupTitle.textContent = title || 'View Details';
        popupBody.innerHTML = content || '<p>No details available.</p>';
        popupModal.classList.add('active');

        // Prevent body scroll when popup is open
        document.body.style.overflow = 'hidden';
    }
}

function closePopup() {
    const popupModal = document.getElementById('popupModal');
    if (popupModal) {
        popupModal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

// Initialize popup close handlers
document.addEventListener('DOMContentLoaded', () => {
    const popupClose = document.getElementById('popupClose');
    const popupModal = document.getElementById('popupModal');

    if (popupClose) {
        popupClose.addEventListener('click', closePopup);
    }

    if (popupModal) {
        popupModal.addEventListener('click', (e) => {
            if (e.target === popupModal) {
                closePopup();
            }
        });

        // Close popup on Escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && popupModal.classList.contains('active')) {
                closePopup();
            }
        });
    }
});

// Make functions globally available
window.showPopup = showPopup;
window.closePopup = closePopup;

// Initialize the application
const router = new Router();
router.render();