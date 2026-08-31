# laravel-job-tracking
Job Tracking turns queued Laravel jobs into pollable **background tasks**: dispatch a job with tracking, hand the returned uuid to your client, let it poll the task status, then read the result and download the produced files.
