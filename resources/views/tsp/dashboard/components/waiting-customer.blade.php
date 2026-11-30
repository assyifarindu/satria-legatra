<div class="card contract-type-composition-card h-100">

    <div class="card-body">

        <h5 class="header-title mb-3">
            Waiting Customer (Negotiation)
        </h5>

        <div class="row align-items-center">

            <!-- Donut Chart -->
            <div class="col-md-6">
                <div id="waiting-customer-chart" class="waiting-customer-chart"></div>
            </div>

            <!-- Top 5 Customer & SLA -->
            <div class="col-md-6 d-flex flex-column">

                <div class="waiting-customer-title mb-2">
                    Top 5 Waiting Customer
                </div>

                <!-- Customer List -->
                <div id="waiting-customer-legend" class="waiting-customer-list"
                    style="
                        max-height: 110px;
                        overflow-y: auto;
                        overflow-x: hidden;
                        flex-shrink: 0;
                    ">
                    <!-- Data dari AJAX -->
                </div>

                <!-- SLA Negotiation -->
                <div class="sla-card-negotiation mt-3"
                    style="
                        position: relative;
                        flex-shrink: 0;
                        width: 100%;
                    ">

                    <div class="sla-label">
                        Achievement SLA Negotiation
                    </div>

                    <div class="sla-progress-wrapper">
                        <div class="sla-circle negotiation-sla" id="sla-negotiation-circle">
                            <span id="ach-sla-negotiation">0%</span>
                        </div>
                    </div>

                </div>

            </div>
        </div>

        {{-- <div class="row g-2">

            <!-- SLA User -->
            <div class="col-12">



            </div>
        </div> --}}

    </div>

</div>
