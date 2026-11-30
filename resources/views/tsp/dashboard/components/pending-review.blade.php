<div class="card dashboard-card h-100">

    <div class="card-body">

        <h5 class="header-title mb-1">
            Pending Review
        </h5>
        <div class="text-muted small mb-1">
            Operational Monitoring - kondisi saat ini
        </div>

        <!-- Review Status -->
        <div class="row g-2">

            <!-- User Review -->
            <div class="col-4">

                <div class="review-metric-card user-review">

                    <div class="review-icon">
                        <i class="fas fa-users"></i>
                    </div>

                    <div class="review-label">
                        User Review
                    </div>

                    <div class="review-value" id="user-review-value">
                        0
                    </div>

                </div>

            </div>


            <!-- Committee Review -->
            <div class="col-4">

                <div class="review-metric-card committee-review">

                    <div class="review-icon">
                        <i class="fas fa-users"></i>
                    </div>

                    <div class="review-label">
                        Committee Review
                    </div>

                    <div class="review-value" id="committee-review-value">
                        0
                    </div>

                </div>

            </div>


            <!-- BOD Review -->
            <div class="col-4">

                <div class="review-metric-card bod-review">

                    <div class="review-icon">
                        <i class="fas fa-check"></i>
                    </div>

                    <div class="review-label">
                        BOD Review
                    </div>

                    <div class="review-value" id="bod-review-value">
                        0
                    </div>

                </div>

            </div>

        </div>


        <!-- SLA -->
        <div class="sla-title">
            Achievement SLA
        </div>
        <div class="text-muted small mb-1">
            Performance Monitoring - akumulasi dokumen yang telah menyelesaikan masing-masing fase
        </div>

        <div class="row g-2">

            <!-- SLA User -->
            <div class="col-4">

                <div class="sla-card">

                    <div class="sla-label">
                        Achievement SLA User
                    </div>

                    <div class="sla-progress-wrapper">

                        <div class="sla-circle user-sla" id="sla-user-circle">
                            <span id="ach-sla-user">
                                0%
                            </span>
                        </div>

                    </div>

                </div>

            </div>


            <!-- SLA Committee -->
            <div class="col-4">

                <div class="sla-card">

                    <div class="sla-label">
                        Achievement SLA Committee
                    </div>

                    <div class="sla-progress-wrapper">

                        <div class="sla-circle committee-sla" id="sla-committee-circle">
                            <span id="ach-sla-committee">
                                0%
                            </span>
                        </div>

                    </div>

                </div>

            </div>

            <!-- SLA BOD -->
            <div class="col-4">

                <div class="sla-card">

                    <div class="sla-label">
                        Achievement SLA BOD
                    </div>

                    <div class="sla-progress-wrapper">

                        <div class="sla-circle bod-sla" id="sla-bod-circle">
                            <span id="ach-sla-bod">
                                0%
                            </span>
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>
