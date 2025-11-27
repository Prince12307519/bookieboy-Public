<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Log errors to a file for tracking
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');

// Start session
session_start();

// For debugging - comment out the redirect
// if (isset($_SESSION['logged_in']) && $_SESSION['logged_in']) {
//     header("Location: library_search.php");
//     exit();
// }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - BookieBoy</title>
    <!-- Immediately apply theme before any content loads to prevent flash -->
    <script>
        // Consistent theme handling across all pages
        (function() {
            const savedTheme = localStorage.getItem('theme') || localStorage.getItem('darkMode') || localStorage.getItem('bookieboyTheme');
            const isDark = savedTheme === 'dark' || savedTheme === 'true';
            document.documentElement.classList.toggle('dark', isDark);
            document.querySelector('html').classList.toggle('dark', isDark);
            if (isDark) {
                document.body ? document.body.classList.add('dark') : 
                    window.addEventListener('DOMContentLoaded', () => document.body.classList.add('dark'));
            } else {
                document.body ? document.body.classList.remove('dark') : 
                    window.addEventListener('DOMContentLoaded', () => document.body.classList.remove('dark'));
            }
        })();
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.remixicon.com/releases/v2.5.0/remixicon.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Firebase SDK -->
    <script src="https://www.gstatic.com/firebasejs/8.10.1/firebase-app.js"></script>
    <script src="https://www.gstatic.com/firebasejs/8.10.1/firebase-auth.js"></script>
    <script src="https://www.gstatic.com/firebasejs/8.10.1/firebase-firestore.js"></script>
    <style>
        :root {
            --primary-blue: #0066FF;
            --primary-yellow: #E6FF00;
            --dark-bg: #1a1a1a;
            --light-bg: #f8fafc;
        }

        body {
            font-family: 'Space Grotesk', sans-serif;
            transition: background-color 0.3s ease;
        }

        body.dark {
            background-color: var(--dark-bg);
            color: #ffffff;
        }

        /* Theme Switch Styles */
        .theme-switch {
            width: 48px;
            height: 28px;
            background-color: #E6FF00;
            border-radius: 14px;
            position: relative;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .dark .theme-switch {
            background-color: #0066FF;
        }

        .theme-switch::after {
            content: '';
            width: 22px;
            height: 22px;
            background: white;
            border-radius: 50%;
            position: absolute;
            top: 3px;
            left: 3px;
            transition: transform 0.3s ease;
        }

        .dark .theme-switch::after {
            transform: translateX(20px);
        }

        .book-card {
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .book-card:hover {
            transform: translateY(-10px) scale(1.02);
        }

        .tab-active {
            border-bottom: 2px solid var(--primary-blue);
            color: var(--primary-blue);
        }
        
        .dark .tab-active {
            border-bottom: 2px solid var(--primary-yellow);
            color: var(--primary-yellow);
        }
    </style>
</head>
<body class="min-h-screen bg-light-bg dark:bg-dark-bg transition-colors duration-500">
    <nav class="fixed top-0 left-0 right-0 bg-white dark:bg-gray-800 shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <a href="/" class="flex items-center">
                        <i class="ri-book-open-line text-2xl text-[#0066FF] dark:text-[#E6FF00] mr-2"></i>
                        <span class="text-xl font-semibold dark:text-white">BookieBoy</span>
                    </a>
                </div>
                <div class="flex items-center gap-6">
                    <div class="theme-switch" role="button" aria-label="Toggle theme"></div>
                </div>
            </div>
        </div>
    </nav>

    <div class="min-h-screen flex flex-col justify-center py-12 sm:px-6 lg:px-8 mt-16">
        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <h2 class="text-3xl light:text-black font-extrabold text-center  dark:text-white ">Welcome Back!</h2>
            <p class="mt-2 text-center text-gray-600 dark:text-gray-400">Sign in to continue</p>
            
            <div class="flex justify-center mt-6">
                <div class="flex space-x-4 border-b border-gray-300 dark:border-gray-700">
                    <button id="login-tab" class="px-4 py-2 text-sm font-medium tab-active">Sign In</button>
                    <button id="signup-tab" class="px-4 py-2 text-sm font-medium text-gray-500 dark:text-gray-400">Sign Up</button>
                </div>
            </div>
        </div>

        <div class="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
            <!-- Login Form -->
            <div id="login-form" class="bg-white dark:bg-gray-800 py-8 px-4 shadow-lg rounded-2xl sm:px-10">
                <form id="loginForm" class="space-y-6">
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Email address</label>
                        <div class="mt-1">
                            <input id="email" name="email" type="email" required 
                                class="appearance-none block w-full px-3 py-2 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 
                                focus:outline-none focus:ring-[#0066FF] focus:border-[#0066FF] 
                                dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-[#E6FF00] dark:focus:border-[#E6FF00]
                                sm:text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Password</label>
                        <div class="mt-1">
                            <input id="password" name="password" type="password" required 
                                class="appearance-none block w-full px-3 py-2 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 
                                focus:outline-none focus:ring-[#0066FF] focus:border-[#0066FF] 
                                dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-[#E6FF00] dark:focus:border-[#E6FF00]
                                sm:text-sm">
                        </div>
                        <div class="flex justify-end mt-1">
                            <a href="#" id="forgot-password" class="text-sm text-[#0066FF] hover:text-blue-600 dark:text-[#E6FF00] dark:hover:text-yellow-300">Forgot Password?</a>
                        </div>
                    </div>

                    <div>
                        <button type="submit" 
                            class="w-full flex justify-center py-2 px-4 border border-transparent rounded-xl shadow-sm text-sm font-medium 
                            text-white bg-[#0066FF] hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#0066FF] 
                            dark:bg-[#E6FF00] dark:text-black dark:hover:bg-yellow-300 dark:focus:ring-[#E6FF00] dark:focus:ring-offset-gray-800 
                            transition-colors duration-200">
                            Sign in
                        </button>
                    </div>
                </form>

                <div class="mt-6">
                    <div class="relative">
                        <div class="absolute inset-0 flex items-center">
                            <div class="w-full border-t border-gray-300 dark:border-gray-600"></div>
                        </div>
                        <div class="relative flex justify-center text-sm">
                            <span class="px-2 bg-white dark:bg-gray-800 text-gray-500 dark:text-gray-400">Or continue with</span>
                        </div>
                    </div>

                    <div class="mt-6 grid grid-cols-2 gap-3">
                        <button id="googleSignIn" 
                            class="w-full inline-flex justify-center py-2 px-4 border border-gray-300 rounded-xl shadow-sm 
                            bg-white text-sm font-medium text-gray-500 hover:bg-gray-50 
                            dark:bg-gray-700 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-600
                            transition-colors duration-200">
                            <img src="https://www.google.com/favicon.ico" alt="Google" class="h-5 w-5 mr-2">
                            <span>Google</span>
                        </button>
                        <button id="guestSignIn" 
                            class="w-full inline-flex justify-center py-2 px-4 border border-gray-300 rounded-xl shadow-sm 
                            bg-white text-sm font-medium text-gray-500 hover:bg-gray-50 
                            dark:bg-gray-700 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-600
                            transition-colors duration-200">
                            <i class="ri-user-line h-5 w-5 mr-2"></i>
                            <span>Guest</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Sign Up Form (Hidden by default) -->
            <div id="signup-form" class="bg-white dark:bg-gray-800 py-8 px-4 shadow-lg rounded-2xl sm:px-10 hidden">
                <form id="signupForm" class="space-y-6">
                    <div>
                        <label for="signup-name" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Your name</label>
                        <div class="mt-1">
                            <input id="signup-name" name="name" type="text" required 
                                class="appearance-none block w-full px-3 py-2 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 
                                focus:outline-none focus:ring-[#0066FF] focus:border-[#0066FF] 
                                dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-[#E6FF00] dark:focus:border-[#E6FF00]
                                sm:text-sm">
                        </div>
                    </div>
                    
                    <div>
                        <label for="signup-email" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Email address</label>
                        <div class="mt-1">
                            <input id="signup-email" name="email" type="email" required 
                                class="appearance-none block w-full px-3 py-2 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 
                                focus:outline-none focus:ring-[#0066FF] focus:border-[#0066FF] 
                                dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-[#E6FF00] dark:focus:border-[#E6FF00]
                                sm:text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="signup-password" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Password</label>
                        <div class="mt-1">
                            <input id="signup-password" name="password" type="password" required 
                                class="appearance-none block w-full px-3 py-2 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 
                                focus:outline-none focus:ring-[#0066FF] focus:border-[#0066FF] 
                                dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-[#E6FF00] dark:focus:border-[#E6FF00]
                                sm:text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="signup-confirm-password" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Confirm Password</label>
                        <div class="mt-1">
                            <input id="signup-confirm-password" name="confirm-password" type="password" required 
                                class="appearance-none block w-full px-3 py-2 border border-gray-300 rounded-xl shadow-sm placeholder-gray-400 
                                focus:outline-none focus:ring-[#0066FF] focus:border-[#0066FF] 
                                dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-[#E6FF00] dark:focus:border-[#E6FF00]
                                sm:text-sm">
                        </div>
                    </div>

                    <div>
                        <button type="submit" 
                            class="w-full flex justify-center py-2 px-4 border border-transparent rounded-xl shadow-sm text-sm font-medium 
                            text-white bg-[#0066FF] hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#0066FF] 
                            dark:bg-[#E6FF00] dark:text-black dark:hover:bg-yellow-300 dark:focus:ring-[#E6FF00] dark:focus:ring-offset-gray-800 
                            transition-colors duration-200">
                            Create Account
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Theme Switch -->
    <div id="theme-toggle" class="fixed top-6 right-6 p-2 rounded-full bg-white dark:bg-gray-800 shadow-lg cursor-pointer z-10" role="button" aria-label="Toggle theme">
        <i class="ri-moon-line text-blue-500 text-xl"></i>
    </div>

    <!-- Load Firebase Config first -->
    <script src="firebase-config.js"></script>
    <script>
        // Initialize favorites manager if needed
        if (typeof favoritesManager !== 'undefined') {
            favoritesManager.initialize();
        }

        // Theme Toggle
        const themeSwitch = document.querySelector('.theme-switch');
        const body = document.body;

        function toggleTheme() {
            body.classList.toggle('dark');
            const isDark = body.classList.contains('dark');
            localStorage.setItem('bookieboyTheme', isDark);
        }

        // Check for saved theme preference
        if (localStorage.getItem('bookieboyTheme') === 'light') {
            body.classList.remove('dark');
        } else if (localStorage.getItem('bookieboyTheme') === 'true' || localStorage.getItem('darkMode') === 'true') {
            // Support both new and old storage keys for backward compatibility
            body.classList.add('dark');
        }

        themeSwitch.addEventListener('click', toggleTheme);

        // Tab switching
        const loginTab = document.getElementById('login-tab');
        const signupTab = document.getElementById('signup-tab');
        const loginForm = document.getElementById('login-form');
        const signupForm = document.getElementById('signup-form');

        loginTab.addEventListener('click', () => {
            loginTab.classList.add('tab-active');
            signupTab.classList.remove('tab-active');
            signupTab.classList.add('text-gray-500', 'dark:text-gray-400');
            
            loginForm.classList.remove('hidden');
            signupForm.classList.add('hidden');
        });

        signupTab.addEventListener('click', () => {
            signupTab.classList.add('tab-active');
            signupTab.classList.remove('text-gray-500', 'dark:text-gray-400');
            loginTab.classList.remove('tab-active');
            
            signupForm.classList.remove('hidden');
            loginForm.classList.add('hidden');
        });

        // Form submission - Login
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;

            auth.signInWithEmailAndPassword(email, password)
                .then(function(userCredential) {
                    const user = userCredential.user;
                    
                    // Get display name
                    const displayName = user.displayName || user.email.split('@')[0];
                    
                    // Store in session storage for the client side
                    sessionStorage.setItem('username', displayName);
                    sessionStorage.setItem('userId', user.uid);
                    
                    // Set PHP session
                    return fetch('login_handler.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            uid: user.uid,
                            email: user.email,
                            displayName: displayName
                        })
                    });
                })
                .then(function(response) {
                    if (response.ok) {
                        window.location.href = 'library_search.php';
                    }
                })
                .catch(function(error) {
                    alert('Error signing in: ' + error.message);
                    console.error('Sign in error:', error);
                });
        });

        // Form submission - Sign Up
        document.getElementById('signupForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const name = document.getElementById('signup-name').value;
            const email = document.getElementById('signup-email').value;
            const password = document.getElementById('signup-password').value;
            const confirmPassword = document.getElementById('signup-confirm-password').value;
            
            // Validate password match
            if (password !== confirmPassword) {
                alert('Passwords do not match');
                return;
            }
            
            // Create user
            auth.createUserWithEmailAndPassword(email, password)
                .then(function(userCredential) {
                    const user = userCredential.user;
                    
                    // Update profile with name
                    return user.updateProfile({
                        displayName: name
                    }).then(function() {
                        // Store in session storage for the client side
                        sessionStorage.setItem('username', name);
                        sessionStorage.setItem('userId', user.uid);
                        
                        // Set PHP session
                        return fetch('login_handler.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({
                                uid: user.uid,
                                email: user.email,
                                displayName: name
                            })
                        });
                    });
                })
                .then(function(response) {
                    if (response.ok) {
                        window.location.href = 'library_search.php';
                    }
                })
                .catch(function(error) {
                    alert('Error creating account: ' + error.message);
                    console.error('Sign up error:', error);
                });
        });

        // Google Sign In
        document.getElementById('googleSignIn').addEventListener('click', function() {
            const provider = new firebase.auth.GoogleAuthProvider();
            
            auth.signInWithPopup(provider)
                .then(function(result) {
                    const user = result.user;
                    
                    // Store in session storage for the client side
                    sessionStorage.setItem('username', user.displayName);
                    sessionStorage.setItem('userId', user.uid);
                    
                    // Set PHP session
                    return fetch('login_handler.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            uid: user.uid,
                            email: user.email,
                            displayName: user.displayName
                        })
                    });
                })
                .then(function(response) {
                    if (response.ok) {
                        window.location.href = 'library_search.php';
                    }
                })
                .catch(function(error) {
                    alert('Error signing in with Google: ' + error.message);
                    console.error('Google sign in error:', error);
                });
        });

        // Guest Sign In
        document.getElementById('guestSignIn').addEventListener('click', function() {
            // Prompt for a guest name
            const guestName = prompt('Enter your name (or leave blank for random guest name):');
            const finalGuestName = guestName && guestName.trim() !== '' ? 
                                  guestName : 'Guest_' + Math.random().toString(36).substr(2, 9);
            
            auth.signInAnonymously()
                .then(function(result) {
                    // Store in session storage for the client side
                    sessionStorage.setItem('username', finalGuestName);
                    sessionStorage.setItem('userId', result.user.uid);
                    
                    // Set PHP session
                    return fetch('login_handler.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            uid: result.user.uid,
                            displayName: finalGuestName,
                            isGuest: true
                        })
                    });
                })
                .then(function(response) {
                    if (response.ok) {
                        window.location.href = 'library_search.php';
                    }
                })
                .catch(function(error) {
                    alert('Error signing in as guest: ' + error.message);
                    console.error('Guest sign in error:', error);
                });
        });

        // Forgot Password functionality
        document.getElementById('forgot-password').addEventListener('click', function(e) {
            e.preventDefault();
            const email = document.getElementById('email').value;
            
            if (!email) {
                alert('Please enter your email address first');
                return;
            }
            
            auth.sendPasswordResetEmail(email)
                .then(function() {
                    alert('Password reset email sent! Please check your inbox.');
                })
                .catch(function(error) {
                    alert('Error sending password reset email: ' + error.message);
                    console.error('Password reset error:', error);
                });
        });
    </script>
    <script src="js/shared_theme.js"></script>
</body>
</html>
