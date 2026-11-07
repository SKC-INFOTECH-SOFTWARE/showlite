
<?php
include "./config/db.php";
include "./config/session.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Master</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        #studentTable {
            table-layout: auto;
            width: 100%;
        }
        #studentTable th, #studentTable td {
            vertical-align: middle;
            word-wrap: break-word;
            white-space: normal;
        }
        #studentTable th {
            font-weight: bold;
        }
        #studentTable td {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #studentTable .actions {
            width: 150px;
            min-width: 150px;
            white-space: nowrap;
        }
        #studentTable .actions button {
            margin: 2px;
        }
        @media (max-width: 768px) {
            #studentTable td {
                max-width: 100px;
            }
            #studentTable .actions {
                width: 120px;
                min-width: 120px;
            }
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</head>
<body class="layout-fixed sidebar-mini bg-white">
    <div class="app-wrapper">
        <main class="app-main">
            <div class="app-content-header">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4 class="text-primary">Student Master</h4>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#studentModal">Add Student</button>
                    </div>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search student...">
                </div>
            </div>
            <div class="app-content">
                <div class="container-fluid">
                    <div id="alertBox"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" id="studentTable">
                            <thead>
                                <tr class="bg-primary text-white">
                                    <th>#</th>
                                    <th>Name</th>
                                    <th>Class</th>
                                    <th>Roll Number</th>
                                    <th>Gender</th>
                                    <th>Date of Birth</th>
                                    <th class="actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="studentTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
        <div class="modal fade" id="studentModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form id="studentForm">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title" id="modalTitle">Student Form</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body row g-3">
                            <input type="hidden" name="student_id" id="student_id">
                            <input type="hidden" name="action" id="action" value="submit">
                            <div class="col-md-6">
                                <label>Name</label>
                                <input type="text" name="name" id="name" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label>Class</label>
                                <select name="class_id" id="class_id" class="form-control" required>
                                    <option value="">Select Class</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label>Roll Number</label>
                                <input type="number" name="roll_number" id="roll_number" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label>Gender</label>
                                <select name="gender" id="gender" class="form-control" required>
                                    <option value="">Select Gender</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label>Date of Birth</label>
                                <input type="date" name="date_of_birth" id="date_of_birth" class="form-control" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn btn-primary">Save</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script>
        $(function() {
            const baseUrl = "https://skcinfotech.in/react_technical_test";

            // Load classes
            function loadClasses() {
                $.ajax({
                    url: `${baseUrl}/api/routes/StudentController/get_classes.php`,
                    type: "GET",
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success" && Array.isArray(response.data)) {
                            let options = '<option value="">Select Class</option>';
                            response.data.forEach(cls => {
                                options += `<option value="${cls.id}">${cls.class_name}</option>`;
                            });
                            $("#class_id").html(options);
                        } else {
                            console.error("Failed to load classes:", response.message || "Invalid response format");
                            $("#alertBox").html('<div class="alert alert-danger">Error fetching classes: ' + (response.message || "Server error") + '</div>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX error:", status, error, xhr.responseText);
                        $("#alertBox").html('<div class="alert alert-danger">Error fetching classes: Unable to connect to server</div>');
                    }
                });
            }

            // Load students
            function loadStudents() {
                $.ajax({
                    url: `${baseUrl}/api/routes/StudentController/get_all.php`,
                    type: "GET",
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success" && Array.isArray(response.data)) {
                            let rows = "";
                            response.data.forEach((student, index) => {
                                rows += `
                                    <tr>
                                        <td>${index + 1}</td>
                                        <td>${student.name}</td>
                                        <td>Class ${student.class_id}</td>
                                        <td>${student.roll_number}</td>
                                        <td>${student.gender}</td>
                                        <td>${student.date_of_birth}</td>
                                        <td class="actions">
                                            <button class="btn btn-sm btn-outline-primary editBtn" data-id="${student.student_id}">Edit</button>
                                            <button class="btn btn-sm btn-outline-danger deleteBtn" data-id="${student.student_id}" data-name="${student.name}">Delete</button>
                                        </td>
                                    </tr>`;
                            });
                            $("#studentTableBody").html(rows);
                        } else {
                            console.error("Failed to load students:", response.message || "Invalid response format");
                            $("#alertBox").html('<div class="alert alert-danger">Error fetching students: ' + (response.message || "Server error") + '</div>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX error:", status, error, xhr.responseText);
                        $("#alertBox").html('<div class="alert alert-danger">Error fetching students: Unable to connect to server</div>');
                    }
                });
            }

            // Search filter
            $("#searchInput").on("keyup", function() {
                const search = this.value.toLowerCase();
                $("#studentTableBody tr").each(function() {
                    $(this).toggle($(this).text().toLowerCase().includes(search));
                });
            });

            // Reset modal for new student
            $("[data-bs-target='#studentModal']").on("click", function() {
                $("#studentForm")[0].reset();
                $("#student_id").val("");
                $("#action").val("submit");
                $("#modalTitle").text("Add Student");
                loadClasses();
            });

            // Fetch student data for edit
            $(document).on("click", ".editBtn", function() {
                const student_id = $(this).data("id");
                $.ajax({
                    url: `${baseUrl}/api/routes/StudentController/get_by_id.php`,
                    type: "GET",
                    data: { student_id: student_id },
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success" && response.data) {
                            const data = response.data;
                            $("#student_id").val(data.student_id || "");
                            $("#name").val(data.name || "");
                            $("#class_id").val(data.class_id || "");
                            $("#roll_number").val(data.roll_number || "");
                            $("#gender").val(data.gender || "");
                            $("#date_of_birth").val(data.date_of_birth || "");
                            $("#action").val("submit");
                            $("#modalTitle").text("Edit Student");
                            loadClasses();
                            new bootstrap.Modal(document.getElementById("studentModal")).show();
                        } else {
                            console.error("Failed to fetch student:", response.message || "Invalid response format");
                            $("#alertBox").html('<div class="alert alert-danger">Error fetching student: ' + (response.message || "Server error") + '</div>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX error:", status, error, xhr.responseText);
                        $("#alertBox").html('<div class="alert alert-danger">Error fetching student data: Unable to connect to server</div>');
                    }
                });
            });

            // Handle student form submission
            $("#studentForm").on("submit", function(e) {
                e.preventDefault();
                const student_id = $("#student_id").val();
                const url = student_id ? `${baseUrl}/api/routes/StudentController/update.php` : `${baseUrl}/api/routes/StudentController/insert.php`;
                $.ajax({
                    url: url,
                    type: "POST",
                    data: $(this).serialize(),
                    dataType: "json",
                    success: function(response) {
                        if (response.status === "success") {
                            $("#alertBox").html('<div class="alert alert-success">' + response.message + '</div>');
                            loadStudents();
                            $("#studentModal").modal("hide");
                        } else {
                            console.error("Failed to save student:", response.message || "Invalid response format");
                            $("#alertBox").html('<div class="alert alert-danger">Error saving student: ' + (response.message || "Server error") + '</div>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX error:", status, error, xhr.responseText);
                        $("#alertBox").html('<div class="alert alert-danger">Error saving student: Unable to connect to server</div>');
                    }
                });
            });

            // Handle delete with confirmation
            $(document).on("click", ".deleteBtn", function() {
                const student_id = $(this).data("id");
                const name = $(this).data("name");
                if (confirm(`Are you sure you want to delete ${name}?`)) {
                    $.ajax({
                        url: `${baseUrl}/api/routes/StudentController/delete.php`,
                        type: "GET",
                        data: { student_id: student_id },
                        dataType: "json",
                        success: function(response) {
                            if (response.status === "success") {
                                $("#alertBox").html('<div class="alert alert-success">' + response.message + '</div>');
                                loadStudents();
                            } else {
                                console.error("Failed to delete student:", response.message || "Invalid response format");
                                $("#alertBox").html('<div class="alert alert-danger">Error deleting student: ' + (response.message || "Server error") + '</div>');
                            }
                        },
                        error: function(xhr, status, error) {
                            console.error("AJAX error:", status, error, xhr.responseText);
                            $("#alertBox").html('<div class="alert alert-danger">Error deleting student: Unable to connect to server</div>');
                        }
                    });
                }
            });

            // Initial load
            loadClasses();
            loadStudents();
        });
    </script>
</body>
</html>