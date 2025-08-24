# Changelog

All notable changes to `laravel-bfl` will be documented in this file.

## [Unreleased]

### Added
- Initial release
- Complete Laravel wrapper for Black Forest Labs FLUX API
- Support for all FLUX models (Pro, Dev, Ultra, Fill, Expand, Canny, Depth)
- Three processing modes: Manual, Synchronous, and Queue-based
- Automatic file downloading and storage with configurable drivers
- Complete job lifecycle management with database persistence
- Built-in Laravel queue job for background processing
- Facade support for convenient access
- Comprehensive test coverage with PHPUnit
- Full PHP 8.1+ type hints and strict types
- Package auto-discovery support
- Configurable cleanup of old completed jobs
- User association support for multi-tenant applications
- Webhook support for job completion notifications
- Progress tracking and detailed job status reporting
- Storage integration with multiple disk drivers
- Error handling with meaningful exception types
- Queue job tagging for monitoring and filtering

### Features
- **BFL Service**: Main service class handling all API interactions
- **BFL Job Model**: Eloquent model with complete job lifecycle management
- **Process BFL Job**: Queue job for background processing
- **BFL Facade**: Convenient facade for easy access
- **Comprehensive Configuration**: Extensive configuration options
- **Database Migration**: Optimized database schema with proper indexing
- **File Storage**: Automatic result downloading and storage
- **Queue Integration**: Built-in Laravel queue support
- **Status Tracking**: Real-time job status and progress tracking
- **Error Handling**: Comprehensive error handling and reporting

### Technical Details
- Laravel 10.x and 11.x support
- PHP 8.1+ requirement
- PSR-4 autoloading
- PSR-12 coding standards
- Full type declarations
- Comprehensive test suite
- Package auto-discovery
- Service provider registration
- Migration publishing
- Configuration publishing