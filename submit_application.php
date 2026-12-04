<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set JSON header
header('Content-Type: application/json');

// Check if form was submitted
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Configuration
$config = [
    'admin_email' => 'Kevin13asante@gmail.com', // Keep this for reference
    'upload_dir' => 'uploads/',
    'applications_dir' => 'applications/',
    'max_file_size' => 10 * 1024 * 1024, // 10MB
    'allowed_types' => ['pdf', 'doc', 'docx']
];

// Create directories if they don't exist
if (!file_exists($config['upload_dir'])) {
    mkdir($config['upload_dir'], 0777, true);
}
if (!file_exists($config['applications_dir'])) {
    mkdir($config['applications_dir'], 0777, true);
}

// Initialize response
$response = [
    'success' => false,
    'message' => '',
    'errors' => []
];

try {
    // Validate required fields
    $required_fields = [
        'firstName', 'lastName', 'email', 'phone', 'nationality',
        'program', 'undergrad', 'gpa', 'researchArea', 'researchStatement',
        'agreeTerms', 'agreePrivacy'
    ];
    
    foreach ($required_fields as $field) {
        if (empty(trim($_POST[$field]))) {
            $response['errors'][] = "Field '$field' is required";
        }
    }
    
    // Validate file uploads
    $required_files = [
        'personalStatement' => 'Personal Statement',
        'transcripts' => 'Academic Transcripts',
        'certificates' => 'Certificates & Diplomas',
        'recommendations' => 'Recommendation Letters',
        'cv' => 'CV/Resume'
    ];
    
    foreach ($required_files as $file_field => $file_name) {
        if (!isset($_FILES[$file_field]) || 
            (is_array($_FILES[$file_field]['name']) && empty(array_filter($_FILES[$file_field]['name']))) ||
            (!is_array($_FILES[$file_field]['name']) && $_FILES[$file_field]['error'] === UPLOAD_ERR_NO_FILE)) {
            $response['errors'][] = "$file_name is required";
        }
    }
    
    // If there are errors, return them
    if (!empty($response['errors'])) {
        http_response_code(400);
        $response['message'] = 'Please fill all required fields and upload required documents';
        echo json_encode($response);
        exit;
    }
    
    // Process file uploads
    $uploaded_files = [];
    $file_fields = [
        'personalStatement' => 'Personal Statement',
        'transcripts' => 'Academic Transcripts',
        'certificates' => 'Certificates & Diplomas', 
        'recommendations' => 'Recommendation Letters',
        'publicationsFiles' => 'Publications',
        'cv' => 'CV/Resume'
    ];
    
    foreach ($file_fields as $field => $description) {
        if (isset($_FILES[$field])) {
            $files = $_FILES[$field];
            
            // Handle multiple files
            if (is_array($files['name'])) {
                foreach ($files['name'] as $index => $name) {
                    if (!empty($name) && $files['error'][$index] === UPLOAD_ERR_OK) {
                        $file_result = processFileUpload($files, $index, $config, $description);
                        if ($file_result) {
                            $uploaded_files[] = $file_result;
                        }
                    }
                }
            } 
            // Handle single file
            elseif ($files['error'] === UPLOAD_ERR_OK && !empty($files['name'])) {
                $file_result = processFileUpload($files, null, $config, $description);
                if ($file_result) {
                    $uploaded_files[] = $file_result;
                }
            }
        }
    }
    
    // Save application to file (instead of email)
    $application_saved = saveApplicationToFile($_POST, $uploaded_files, $config);
    
    // Prepare success response
    $response['success'] = true;
    $response['message'] = 'Application submitted successfully! We will review your application and contact you within 2-3 weeks.';
    $response['application_id'] = date('Ymd-His') . '-' . uniqid();
    $response['files_uploaded'] = count($uploaded_files);
    
    http_response_code(200);
    
} catch (Exception $e) {
    http_response_code(500);
    $response['message'] = 'An error occurred while processing your application. Please try again.';
    $response['error'] = $e->getMessage();
}

echo json_encode($response);

// Helper function to process file uploads
function processFileUpload($file, $index, $config, $description) {
    $name = is_null($index) ? $file['name'] : $file['name'][$index];
    $tmp_name = is_null($index) ? $file['tmp_name'] : $file['tmp_name'][$index];
    $size = is_null($index) ? $file['size'] : $file['size'][$index];
    $error = is_null($index) ? $file['error'] : $file['error'][$index];
    
    // Check for upload errors
    if ($error !== UPLOAD_ERR_OK) {
        throw new Exception("Error uploading file: $name");
    }
    
    // Check file size
    if ($size > $config['max_file_size']) {
        throw new Exception("File too large: $name");
    }
    
    // Check file type
    $file_extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($file_extension, $config['allowed_types'])) {
        throw new Exception("Invalid file type for $name");
    }
    
    // Generate secure filename
    $safe_name = time() . '_' . uniqid() . '_' . preg_replace("/[^a-zA-Z0-9._-]/", "_", $name);
    $file_path = $config['upload_dir'] . $safe_name;
    
    // Move uploaded file
    if (!move_uploaded_file($tmp_name, $file_path)) {
        throw new Exception("Failed to save file: $name");
    }
    
    return [
        'original_name' => $name,
        'saved_name' => $safe_name,
        'file_path' => $file_path,
        'description' => $description,
        'size' => $size
    ];
}

// Function to save application data to file
function saveApplicationToFile($form_data, $uploaded_files, $config) {
    $application_id = date('Ymd-His') . '-' . uniqid();
    $timestamp = date('Y-m-d H:i:s');
    
    // Create application data array
    $application_data = [
        'application_id' => $application_id,
        'timestamp' => $timestamp,
        'personal_info' => [
            'firstName' => $form_data['firstName'],
            'lastName' => $form_data['lastName'],
            'email' => $form_data['email'],
            'phone' => $form_data['phone'],
            'nationality' => $form_data['nationality']
        ],
        'academic_background' => [
            'program' => $form_data['program'],
            'program_name' => getProgramName($form_data['program']),
            'undergrad' => $form_data['undergrad'],
            'postgrad' => $form_data['postgrad'] ?? 'N/A',
            'gpa' => $form_data['gpa']
        ],
        'research_interests' => [
            'researchArea' => $form_data['researchArea'],
            'researchArea_name' => getResearchAreaName($form_data['researchArea']),
            'researchStatement' => $form_data['researchStatement'],
            'publications' => $form_data['publications'] ?? 'None'
        ],
        'files' => []
    ];
    
    // Add file information
    foreach ($uploaded_files as $file) {
        $application_data['files'][] = [
            'description' => $file['description'],
            'original_name' => $file['original_name'],
            'saved_name' => $file['saved_name'],
            'size' => $file['size']
        ];
    }
    
    // Save as JSON file
    $json_file = $config['applications_dir'] . $application_id . '.json';
    file_put_contents($json_file, json_encode($application_data, JSON_PRETTY_PRINT));
    
    // Also append to a master log file
    $log_entry = "
=================================================================
APPLICATION RECEIVED: {$application_id}
Time: {$timestamp}
Name: {$form_data['firstName']} {$form_data['lastName']}
Email: {$form_data['email']}
Program: " . getProgramName($form_data['program']) . "
Research Area: " . getResearchAreaName($form_data['researchArea']) . "
Files Uploaded: " . count($uploaded_files) . "
=================================================================\n\n";
    
    file_put_contents($config['applications_dir'] . 'applications.log', $log_entry, FILE_APPEND);
    
    return true;
}

// Helper function to get program name
function getProgramName($programCode) {
    $programs = [
        'phd' => 'PhD in Cybersecurity',
        'mphil' => 'MPhil in Cybersecurity',
        'phd-cs' => 'PhD in Computer Science',
        'mphil-cs' => 'MPhil in Computer Science'
    ];
    return $programs[$programCode] ?? $programCode;
}

// Helper function to get research area name
function getResearchAreaName($areaCode) {
    $areas = [
        'ai-security' => 'AI Security & Adversarial ML',
        'network-security' => 'Network & System Security',
        'privacy' => 'Privacy-Preserving Technologies',
        'threat-intel' => 'Threat Intelligence & Analysis',
        'crypto' => 'Cryptography & Secure Protocols',
        'other' => 'Other'
    ];
    return $areas[$areaCode] ?? $areaCode;
}
?>