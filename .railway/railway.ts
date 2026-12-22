import { defineRailway, github, project, service, volume } from "railway/iac";

// Railway settings for the OrderRest app service, replacing railway.json
// (Config as Code stops being read on 2027-01-01).
//
// Railway does not read this file on deploy: changes take effect when someone
// runs `railway config plan` then `railway config apply` for an environment.
// Variables stay in the Railway dashboard (unmanaged); MySQL and the backup
// buckets are not managed here.

// This repository manages only its own resources in the environment.
export const partial = "restaurant-hub";

export default defineRailway((ctx) => {
  const production = ctx.isEnvironment("production");

  // Uploaded menu photos and logos (Laravel's public disk). Must stay attached.
  const uploads = volume("restaurant-hub-volume", { region: "europe-west4-drams3a", sizeMB: 500 });

  const restaurantHub = service("restaurant-hub", {
    // Production deploys from main, staging from the staging branch.
    source: github("gorhovagimyan1/restaurant-hub", {
      branch: production ? "main" : "staging",
      checkSuites: true,
    }),
    build: { buildEnvironment: "V3", builder: "DOCKERFILE", dockerfilePath: "Dockerfile" },
    // Laravel's health route; a deploy only goes live once it answers.
    healthcheck: "/up",
    healthcheckTimeout: 120,
    replicas: { "europe-west4-drams3a": 1 },
    deploy: {
      ipv6EgressEnabled: true,
      // As in railway.json: restart a crashed app, up to 10 times in a row.
      restartPolicyType: "ON_FAILURE",
      restartPolicyMaxRetries: 10,
    },
    volumeMounts: { "/app/storage/app/public": uploads },
    domains: [production ? "orderrest.com" : "staging.orderrest.com"],
  });

  return project("bubbly-charisma", {
    variables: { managed: false },
    resources: [restaurantHub, uploads],
  });
});
